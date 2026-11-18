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
    import type { CategoriaLegenda, ModalidadeInforme, RegistroLegenda, TarefaEnquete, TipoCampoInforme } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import PerfisModalidade from './PerfisModalidade.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import {
        ArrowDownOutline,
        ArrowLeftOutline,
        ArrowRightOutline,
        ArrowUpOutline,
        ChevronDownOutline,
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
    ];

    let codigo = $state('');
    // Modalidade de fluxo da modalidade: define a fila de tarefas do informe que
    // usar a modalidade. Vazio ('' ) = nada escolhido: a escolha é obrigatória.
    let tipoid = $state<number | ''>('');
    // Modalidade de check-list herdada pelo formulário (0 = sem check-list, §11).
    let informemodalidadeid = $state(0);
    let tipos = $state<TipoInforme[]>([]);
    // Perfis que veem a modalidade na escolha do informe (vazio = todos).
    let perfis = $state<string[]>([]);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Uma coluna nasce com um campo: coluna vazia não passa na validação.
    let colunas = $state<ColunaNova[]>([{ titulo: '', linha: 1, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }] }]);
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
    // Campo de legenda com modalidade restrita: a modalidade de formulário precisa de
    // perfis e fluxo restritos (Pedagogo, Psicopedagogo e Gestor acadêmico).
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
    // "Fora do fluxo" é da modalidade de fluxo: só com ela o campo pode ser de
    // responsabilidade do acompanhante (§11). O `forafluxo` chega como 0/1.
    let foraDoFluxo = $derived(!!tipoSelecionado && Number(tipoSelecionado.forafluxo ?? 0) === 1);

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
                    })),
                }))
                : [{
                    titulo: 'Formulário',
                    linha: 1,
                    campos: (registro.areas.length
                            ? registro.areas
                            : [{ nome: '', tipo: 'texto' as TipoCampoInforme, responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }])
                        .map((area) => ({
                            rotulo: area.nome,
                            tipo: tipoDoCampo(area.tipo),
                            responsavel: area.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                            categoriaid: Number(area.categoriaid ?? 0),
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
        const nova: ColunaNova = { titulo: '', linha, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }] };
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
        colunas = [...colunas, { titulo: '', linha, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }] }];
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
        colunas[indice].campos = [...colunas[indice].campos, { rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }];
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
        if (!codigo.trim()) {
            erro = 'O título da modalidade de formulário ainda não foi gerada. Atualize a página e tente de novo.';
            return;
        }
        if (!tipoid) {
            erro = 'Escolha a modalidade de fluxo.';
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
        colunas = [{ titulo: '', linha: 1, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }] }];
        perfis = [];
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
            colunas: colunas.map((coluna) => ({
                titulo: coluna.titulo.trim(),
                linha: coluna.linha,
                campos: coluna.campos.map((campo) => ({
                    rotulo: campo.rotulo.trim(),
                    tipo: campo.tipo,
                    // Fora do "fora do fluxo" a marcação não vale: o servidor também zera.
                    responsavel: foraDoFluxo ? campo.responsavel : 'encaminhador',
                    // Categoria herdada pelo campo de legenda (0 = todas).
                    categoriaid: campo.tipo === 'legenda' ? campo.categoriaid : 0,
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
        colunas = [{ titulo: '', linha: 1, campos: [{ rotulo: '', tipo: 'texto', responsavel: 'encaminhador' as ResponsavelCampo, categoriaid: 0 }] }];
        perfis = [];
        arquivado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        codigo = c.ok ? c.codigo : '';
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><FilePenOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-im-titulo">{registro ? 'Editar modalidade de formulário' : 'Nova modalidade de formulário'}</h3>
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
        <AvisoEdicao {registro} />
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-im-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de fluxo
                </legend>
                <label class="sys-label" for="gs-im-tipo">
                    Modalidade de fluxo <span class="sys-muted">(obrigatória)</span>
                </label>
                <select id="gs-im-tipo" class="sys-selecao" required aria-required="true" bind:value={tipoid}>
                    <option value="" disabled>Selecione a modalidade…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={Number(tipo.id)}>{tipo.title}</option>
                    {/each}
                </select>
                {#if tipos.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de fluxo cadastrada. Cadastre uma em
                        <strong>Modalidade de fluxo, check-list, legenda e ações</strong> para poder salvar a modalidade.
                    </p>
                {/if}
                {#if tipoSelecionado && tipoSelecionado.tarefas.length}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
                {/if}
            </fieldset>

            <!-- Check-list em card próprio: o formulário que escolhe esta modalidade
                 copia os itens dela no encaminhamento e não escolhe outra (§11). -->
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Check-list
                </legend>
                <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="im" ajuda={false}
                    aoErro={(mensagem) => (erro = mensagem)} />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Colunas e campos do formulário
                </legend>

                <!-- Quantas legendas o tipo "Legenda (lista suspensa)" vai oferecer. -->
                {#if legendasInforme === 0}
                    <Alerta tom="aviso" papel="status">
                        Nenhuma legenda de modalidade de legenda do formulário está cadastrada:
                        o tipo “Legenda (lista suspensa)” fica sem opções e a modalidade
                        não pode ser salva com ele até haver uma legenda em uma modalidade de legenda
                        que não seja <strong>Motivos de ausência</strong> ou
                        <strong>Fatos observados</strong>.
                    </Alerta>
                {:else}
                    <p class="sys-muted">
                        {legendasInforme}
                        {legendasInforme === 1 ? 'legenda de formulário' : 'legendas de formulário'}
                        disponível(is): são as opções do tipo “Legenda (lista suspensa)”.
                    </p>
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
                        class:gs-im-arrastando={arrastandoColuna === colunaIndice}
                        class:gs-im-alvo={alvoColuna === colunaIndice && arrastandoColuna !== colunaIndice}
                        draggable="true"
                        ondragstart={(evento) => iniciarArrasteColuna(evento, colunaIndice)}
                        ondragover={(evento) => sobreColuna(evento, colunaIndice)}
                        ondrop={(evento) => soltarColuna(evento, colunaIndice)}
                        ondragend={(evento) => { evento.stopPropagation(); encerrarArraste(); }}>
                    <fieldset class="gs-im-coluna">
                        <legend>Coluna {posicao + 1}</legend>

                        <!-- A alça arrasta a coluna; os botões são o caminho de teclado. -->
                        <div class="gs-im-arraste">
                            <span class="gs-im-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                            <span class="sys-muted">Arraste a coluna para ordenar</span>
                            <div class="gs-im-mover">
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

                        <ul class="gs-im-campos">
                            {#each coluna.campos as campo, campoIndice (campoIndice)}
                                <li class="gs-im-campo"
                                    class:gs-im-arrastando={campoArrastando(colunaIndice, campoIndice)}
                                    class:gs-im-alvo={campoAlvo(colunaIndice, campoIndice)}
                                    draggable="true"
                                    ondragstart={(evento) => iniciarArrasteCampo(evento, colunaIndice, campoIndice)}
                                    ondragover={(evento) => sobreCampo(evento, colunaIndice, campoIndice)}
                                    ondrop={(evento) => soltarCampo(evento, colunaIndice, campoIndice)}
                                    ondragend={(evento) => { evento.stopPropagation(); encerrarArraste(); }}>
                                    <span class="gs-im-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                                    <span class="gs-im-posicao" aria-hidden="true">{campoIndice + 1}</span>
                                    <div class="gs-im-campo-rotulo">
                                        <label class="sys-label" for={`gs-im-campo-${colunaIndice}-${campoIndice}`}>
                                            Rótulo do campo {campoIndice + 1}
                                        </label>
                                        <input id={`gs-im-campo-${colunaIndice}-${campoIndice}`}
                                            class="sys-campo" type="text" required maxlength="100"
                                            bind:value={campo.rotulo} />
                                    </div>
                                    <div class="gs-im-campo-tipo">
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
                                        <div class="gs-im-campo-tipo">
                                            <label class="sys-label" for={`gs-im-cat-${colunaIndice}-${campoIndice}`}>
                                                Modalidade da legenda
                                            </label>
                                            <select id={`gs-im-cat-${colunaIndice}-${campoIndice}`}
                                                class="sys-selecao" bind:value={campo.categoriaid}>
                                                <option value={0}>Todas as modalidades de legenda do formulário</option>
                                                {#each categoriasInforme as categoria (categoria.id)}
                                                    <option value={categoria.id}>{categoria.title}{categoria.restrita ? ' (restrita)' : ''}</option>
                                                {/each}
                                            </select>
                                        </div>
                                    {/if}
                                    {#if foraDoFluxo}
                                        <div class="gs-im-campo-responsavel">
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
                                    <div class="gs-im-mover">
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
            </fieldset>

            <PerfisModalidade idBase="gs-im-perfil" numero={3} bind:perfis />
            {#if temCampoRestrito}
                <Alerta tom="aviso" papel="status">
                    Um campo usa uma modalidade de legenda restrita (Acontecimentos pessoais ou profissionais):
                    marque só os perfis <strong>Pedagogo</strong>, <strong>Psicopedagogo</strong> e/ou
                    <strong>Gestor acadêmico</strong>, e use uma modalidade de fluxo cujos responsáveis tenham um
                    desses perfis. A gravação recusa o que não seguir a regra.
                </Alerta>
            {/if}

            <CampoArquivado id="gs-im-arquivado" bind:arquivado={arquivado} />

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando || !tipoid || faltaLegenda} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de formulário"
    mensagem={`Salvar a modalidade "${codigo.trim()}" com ${colunas.length} coluna(s) e ${totalCampos} campo(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-im-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-im-coluna {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-200);
        border-radius: var(--sys-raio);
        padding: 0.65rem;
    }
    .gs-im-coluna legend {
        padding: 0 0.35rem;
        font-weight: 600;
        color: var(--sys-texto);
    }
    /* Arraste: a coluna inteira e a linha do campo são arrastáveis; a alça é o
       convite visual e o cursor de mover. */
    .gs-im-coluna,
    .gs-im-campo {
        cursor: grab;
    }
    .gs-im-arrastando {
        opacity: 0.5;
    }
    .gs-im-alvo {
        border-color: var(--sys-acento);
        box-shadow: inset 0 3px 0 var(--sys-acento);
    }
    .gs-im-arraste {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-im-arraste .gs-im-mover {
        margin-left: auto;
    }
    .gs-im-alca {
        display: grid;
        place-items: center;
        color: var(--sys-muted);
    }
    .gs-im-alca :global(svg),
    .gs-im-mover :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-im-posicao {
        display: grid;
        place-items: center;
        width: 1.75rem;
        height: 1.75rem;
        font-weight: 700;
        font-size: 0.8rem;
        color: var(--color-primary-content);
        background: var(--sys-dark);
        align-self: center;
    }
    .gs-im-mover {
        display: inline-flex;
        gap: 0.25rem;
        align-self: center;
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
    .gs-im-campos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-im-campo {
        list-style: none;
        display: flex;
        gap: 0.5rem;
        align-items: end;
        flex-wrap: wrap;
        padding: 0.35rem;
        border: 1px solid transparent;
    }

    @media (prefers-reduced-motion: no-preference) {
        .gs-im-coluna,
        .gs-im-campo {
            transition: box-shadow 0.12s ease, opacity 0.12s ease;
        }
    }
    .gs-im-campo-rotulo {
        flex: 1 1 16rem;
        min-width: 0;
        display: grid;
        gap: 0.2rem;
    }
    .gs-im-campo-tipo {
        flex: 1 1 12rem;
        display: grid;
        gap: 0.2rem;
    }
    .gs-im-campo-responsavel {
        flex: 1 1 12rem;
        display: grid;
        gap: 0.2rem;
    }
</style>
