<script lang="ts">
    // Design de unidade didática: mapa interativo (canvas) no lugar do
    // formulário em etapas. O grafo é uma UI sobre as APIs existentes
    // (`unidade_listar`/`unidade_salvar`/`unidade_excluir` e
    // `competencia_listar`), com o mesmo contrato de gravação, confirmação e
    // auditoria do formulário (AGENTS.md §16). Sem backend novo.
    import { onMount, tick } from 'svelte';
    import type { NodeTypes } from '@xyflow/svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import CanvasGrafo from './mapa/CanvasGrafo.svelte';
    import NoCurriculo from './mapa/NoCurriculo.svelte';
    import PaletaMapa from './mapa/PaletaMapa.svelte';
    import PropriedadesNo from './mapa/PropriedadesNo.svelte';
    import { layoutHierarquico } from './mapa/layoutHierarquico';
    import {
        NIVEL,
        ORDEM_ENTIDADES,
        ORDEM_SALVAR,
        ROTULO_ENTIDADE,
        arestaCanonica,
        type ArestaMapa,
        type EntidadeNo,
        type NoMapa,
        type SelecaoMapa,
    } from './mapa/tipos';
    import type { Competencia } from '../lib/types';
    import { SEM_DATA } from '../lib/datas';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        Ementa,
        ElementoCurricular,
        TipoUnidadeCurricular,
        UnidadeCurricular,
    } from './types';

    let {
        config,
        aoSalvo,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
    } = $props();

    /** Confirmação pendente: gravar o grafo inteiro ou excluir um registro. */
    type Confirmacao = { tipo: 'salvar' } | { tipo: 'excluir'; chave: string };
    /** Métodos do canvas usados pelo painel (o zoom/ajuste ficam nos controles nativos). */
    type ControleMapa = {
        centralizar: () => void;
        focar: (chave: string) => void;
        centroMundo: () => { x: number; y: number };
    };

    const TIPOS_NO: NodeTypes = { curriculo: NoCurriculo };
    /**
     * Competência é criada no fluxo Competências e perfis; o tipo de unidade é
     * criado automaticamente pelas quatro categorias fixas, então nenhum dos
     * dois tem `+ Novo` no mapa.
     */
    const CRIAVEIS: EntidadeNo[] = ['unidade', 'ementa', 'elemento'];

    let nos = $state<NoMapa[]>([]);
    let arestas = $state<ArestaMapa[]>([]);
    // Cadastros da última carga: o Delineamento lê deles a sigla da unidade e o
    // tipo/natureza dos conteúdos, que não estão no nó do mapa.
    let unidadesBase = $state<UnidadeCurricular[]>([]);
    let elementosBase = $state<ElementoCurricular[]>([]);
    // Assinatura de cada nó logo depois de carregar/gravar: é o que define o que
    // ainda está pendente no mapa.
    let inicial = $state<Record<string, string>>({});
    let selecao = $state<SelecaoMapa | null>(null);
    let recusados = $state<string[]>([]);
    /** Vistas do Design: mapa e lista (edição) e Delineamento (leitura). */
    type VistaDesign = 'mapa' | 'lista' | 'delineamento';
    const VISTAS: { valor: VistaDesign; rotulo: string }[] = [
        { valor: 'mapa', rotulo: 'Mapa' },
        { valor: 'lista', rotulo: 'Lista' },
        { valor: 'delineamento', rotulo: 'Delineamento' },
    ];
    let vista = $state<VistaDesign>('mapa');
    let carregando = $state(true);
    let salvando = $state(false);
    let excluindo = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let confirmacao = $state<Confirmacao | null>(null);
    let canvas: ControleMapa | undefined = $state();
    let sequenciaRascunho = 0;
    let tempoRecusa: ReturnType<typeof setTimeout> | undefined;

    let noSelecionado = $derived.by(() => {
        const atual = selecao;
        return atual && atual.tipo === 'no' ? porChave(atual.chave) ?? null : null;
    });

    /** Unidade escolhida no Delineamento (0 = ainda não escolhida). */
    let unidadeDelineada = $state(0);
    let unidadesDisponiveis = $derived(nos.filter((no) => no.entidade === 'unidade' && no.id > 0));
    // Sem escolha explícita, o Delineamento abre na primeira unidade: a vista
    // nunca fica vazia só porque o usuário ainda não passou pelo seletor.
    let unidadeDelineamento = $derived(
        unidadesDisponiveis.find((no) => no.id === unidadeDelineada) ?? unidadesDisponiveis[0] ?? null,
    );

    /** Conteúdo curricular no formato do documento modelo (`modeloDesignUnidadeDidatica.odt`). */
    type ConteudoDelineamento = {
        nome: string;
        descricao: string;
        tipo: string;
        natureza: string;
        competencias: string;
    };
    type EmentaDelineamento = { nome: string; descricao: string; conteudos: ConteudoDelineamento[] };

    let ementasDelineamento = $derived.by((): EmentaDelineamento[] => {
        const unidade = unidadeDelineamento;
        if (!unidade) return [];
        return arestas
            .filter((aresta) => aresta.de === unidade.chave && porChave(aresta.para)?.entidade === 'ementa')
            .map((aresta) => {
                const ementa = porChave(aresta.para);
                const conteudos = arestas
                    .filter((item) => item.de === aresta.para && porChave(item.para)?.entidade === 'elemento')
                    .map((item) => {
                        const no = porChave(item.para);
                        const base = elementosBase.find((elemento) => elemento.id === no?.id);
                        const competencias = arestas
                            .filter((vinculo) => vinculo.de === item.para
                                && porChave(vinculo.para)?.entidade === 'competencia')
                            .map((vinculo) => nomeDe(vinculo.para))
                            .join(', ');
                        const natureza = base
                            ? (base.teoria && base.pratica ? 'Te/Pr'
                                : base.teoria ? 'Te' : base.pratica ? 'Pr' : SEM_DATA)
                            : SEM_DATA;
                        return {
                            nome: no?.nome || 'Sem nome',
                            descricao: no?.descricao || SEM_DATA,
                            tipo: base?.tiposconteudo.join(', ') || SEM_DATA,
                            natureza,
                            competencias: competencias || SEM_DATA,
                        };
                    });
                return { nome: ementa?.nome || 'Sem nome', descricao: ementa?.descricao || SEM_DATA, conteudos };
            });
    });
    let siglaDelineamento = $derived(
        unidadesBase.find((unidade) => unidade.id === unidadeDelineamento?.id)?.sigla.trim() ?? '',
    );

    /**
     * Unidades exibidas no canvas e na lista (vazio = todas).
     *
     * O filtro não altera o mapa: escolhe o ramo exibido — a unidade, o tipo dela
     * e os descendentes (ementas, conteúdos e competências). Rascunhos continuam
     * visíveis, para a criação de um nó novo não ficar escondida pelo filtro.
     */
    let unidadesCanvas = $state<number[]>([]);
    let opcoesUnidades = $derived(nos
        .filter((no) => no.entidade === 'unidade' && no.id > 0)
        .map((no) => ({ id: no.id, nome: no.nome || no.codigo || 'Sem nome' })));

    let chavesVisiveis = $derived.by((): Set<string> | null => {
        if (unidadesCanvas.length === 0) return null;
        const visiveis = new Set<string>();
        const fila = nos
            .filter((no) => no.entidade === 'unidade' && unidadesCanvas.includes(no.id))
            .map((no) => no.chave);
        fila.forEach((chave) => visiveis.add(chave));
        // O tipo da unidade entra como pai: a aresta canônica vai tipo → unidade.
        for (const aresta of arestas) {
            if (fila.includes(aresta.para) && porChave(aresta.de)?.entidade === 'tipo_uc') {
                visiveis.add(aresta.de);
            }
        }
        // Descendentes na ordem do currículo; um vínculo compartilhado entra uma vez.
        for (let indice = 0; indice < fila.length; indice++) {
            for (const aresta of arestas) {
                if (aresta.de !== fila[indice] || visiveis.has(aresta.para)) continue;
                visiveis.add(aresta.para);
                fila.push(aresta.para);
            }
        }
        return visiveis;
    });

    /** Nó exibido: sem filtro vale tudo; rascunho (id 0) é sempre exibido. */
    function visivelNoCanvas(chave: string): boolean {
        const chaves = chavesVisiveis;
        return chaves === null || chaves.has(chave) || porChave(chave)?.id === 0;
    }

    let nosVisiveis = $derived(nos.filter((no) => visivelNoCanvas(no.chave)));
    let arestasVisiveis = $derived(arestas.filter((aresta) =>
        visivelNoCanvas(aresta.de) && visivelNoCanvas(aresta.para)));

    // Um nó que sai do filtro perde a seleção: o painel não edita o que não aparece.
    $effect(() => {
        if (chavesVisiveis === null) return;
        if (selecao?.tipo === 'no' && !visivelNoCanvas(selecao.chave)) selecao = null;
        if (selecao?.tipo === 'aresta'
            && (!visivelNoCanvas(selecao.de) || !visivelNoCanvas(selecao.para))) selecao = null;
    });
    let pendentes = $derived(nos.filter((no) => alterado(no)));
    let status = $derived(
        `${nos.length} nó(s) · ${arestas.length} vínculo(s) · ${pendentes.length} pendência(s) para salvar.`,
    );
    let mensagemConfirmacao = $derived.by(() => {
        const atual = confirmacao;
        if (!atual) return '';
        if (atual.tipo === 'salvar') {
            return `Gravar ${pendentes.length} alteração(ões) do mapa? A gravação usa o mesmo serviço do `
                + 'formulário e fica registrada na auditoria.';
        }
        const no = porChave(atual.chave);
        return `Excluir ${(ROTULO_ENTIDADE[no?.entidade ?? 'tipo_uc']).toLowerCase()} `
            + `“${no?.nome || 'sem nome'}”? Os vínculos que apontam para ele são limpos em cascata e a `
            + 'exclusão entra na auditoria.';
    });

    onMount(async () => {
        await carregar();
        await tick();
        canvas?.centralizar();
    });
    onMount(() => () => {
        if (tempoRecusa) clearTimeout(tempoRecusa);
    });

    function porChave(chave: string): NoMapa | undefined {
        return nos.find((no) => no.chave === chave);
    }

    /** Aresta canônica do par, ou nulo quando o vínculo não pode existir. */
    function validarConexao(deChave: string, paraChave: string): ArestaMapa | null {
        const de = porChave(deChave);
        const para = porChave(paraChave);
        if (!de || !para || de.chave === para.chave) return null;
        const par = arestaCanonica(de.entidade, para.entidade);
        if (!par) return null;
        // O tipo da unidade é automático: não entra por conexão no mapa.
        if (par.de === 'tipo_uc') return null;
        const origem = de.entidade === par.de ? de.chave : para.chave;
        const destino = de.entidade === par.de ? para.chave : de.chave;
        if (arestas.some((aresta) => aresta.de === origem && aresta.para === destino)) return null;
        return { de: origem, para: destino };
    }

    function nomeDe(chave: string): string {
        return porChave(chave)?.nome || 'sem nome';
    }

    /** Nós que apontam para este (o vínculo é a aresta que chega). */
    function entradas(chave: string, entidade: EntidadeNo): string[] {
        return arestas
            .filter((aresta) => aresta.para === chave && porChave(aresta.de)?.entidade === entidade)
            .map((aresta) => aresta.de);
    }

    /** Nós para os quais este aponta. */
    function saidas(chave: string, entidade: EntidadeNo): string[] {
        return arestas
            .filter((aresta) => aresta.de === chave && porChave(aresta.para)?.entidade === entidade)
            .map((aresta) => aresta.para);
    }

    /**
     * Vínculos que este nó grava no servidor (o que o payload leva). A direção
     * da aresta é a do currículo: o tipo chega na unidade, a unidade chega na
     * ementa, a ementa chega no elemento e o elemento aponta para a competência.
     */
    function vinculosDe(chave: string): string[] {
        const no = porChave(chave);
        if (!no) return [];
        // O tipo da unidade é a categoria escolhida nas propriedades (criada
        // automaticamente ao salvar), não uma aresta editável do mapa.
        if (no.entidade === 'unidade') return [];
        if (no.entidade === 'ementa') return entradas(chave, 'unidade').sort();
        if (no.entidade === 'elemento') {
            return [...entradas(chave, 'ementa'), ...saidas(chave, 'competencia')].sort();
        }
        return [];
    }

    function assinatura(no: NoMapa): string {
        return JSON.stringify({ nome: no.nome, codigo: no.codigo,
            tiponome: no.tiponome ?? '', vinculos: vinculosDe(no.chave) });
    }

    function snapshot(): Record<string, string> {
        const saida: Record<string, string> = {};
        for (const no of nos) {
            saida[no.chave] = assinatura(no);
        }
        return saida;
    }

    function alterado(no: NoMapa): boolean {
        return no.id === 0 || inicial[no.chave] !== assinatura(no);
    }

    /** Listas do currículo da API; competências vêm do fluxo de competências. */
    async function carregar(): Promise<void> {
        const lista = await operationApi<{
            tipos: TipoUnidadeCurricular[];
            unidades: UnidadeCurricular[];
            ementas: Ementa[];
            elementos: ElementoCurricular[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }

        const listaCompetencias = await operationApi<{ competencias: Competencia[] }>(
            config.apiUrl, config.sesskey, 'competencia_listar',
        );
        carregando = false;
        if (!listaCompetencias.ok) {
            erro = listaCompetencias.error;
            montarMapa(lista.tipos, lista.unidades, lista.ementas, lista.elementos, []);
            return;
        }
        erro = '';
        montarMapa(lista.tipos, lista.unidades, lista.ementas, lista.elementos, listaCompetencias.competencias);
    }

    /** Monta nós e arestas a partir das listas, preservando as posições já ajustadas. */
    function montarMapa(
        tipos: TipoUnidadeCurricular[],
        unidades: UnidadeCurricular[],
        ementas: Ementa[],
        elementos: ElementoCurricular[],
        competencias: Competencia[],
    ): void {
        unidadesBase = unidades;
        elementosBase = elementos;
        // Unidade excluída sai do filtro: um id morto esconderia o mapa inteiro.
        unidadesCanvas = unidadesCanvas.filter((id) => unidades.some((unidade) => unidade.id === id));
        const posicoes = new Map(nos.map((no) => [`${no.entidade}:${no.id}`, { x: no.x, y: no.y }]));
        const chave = (entidade: EntidadeNo, id: number) => `${entidade}:${id}`;
        const novos: NoMapa[] = [];

        for (const tipo of tipos) {
            novos.push({
                chave: chave('tipo_uc', tipo.id), entidade: 'tipo_uc', id: tipo.id,
                nome: tipo.name, codigo: tipo.title, descricao: '', x: 0, y: 0,
            });
        }
        for (const unidade of unidades) {
            novos.push({
                chave: chave('unidade', unidade.id), entidade: 'unidade', id: unidade.id,
                nome: unidade.name, codigo: unidade.title, descricao: unidade.description ?? '',
                tiponome: unidade.tiponome, x: 0, y: 0,
            });
        }
        for (const ementa of ementas) {
            novos.push({
                chave: chave('ementa', ementa.id), entidade: 'ementa', id: ementa.id,
                nome: ementa.name, codigo: ementa.title, descricao: ementa.description ?? '', x: 0, y: 0,
            });
        }
        for (const elemento of elementos) {
            novos.push({
                chave: chave('elemento', elemento.id), entidade: 'elemento', id: elemento.id,
                nome: elemento.name, codigo: elemento.title, descricao: elemento.description ?? '', x: 0, y: 0,
            });
        }
        for (const competencia of competencias) {
            novos.push({
                chave: chave('competencia', competencia.id), entidade: 'competencia', id: competencia.id,
                nome: competencia.name, codigo: competencia.title, descricao: '', x: 0, y: 0,
            });
        }

        const calculadas = layoutHierarquico(novos, NIVEL);
        for (const no of novos) {
            const anterior = posicoes.get(no.chave);
            const calculada = calculadas.get(no.chave);
            no.x = anterior?.x ?? calculada?.x ?? 40;
            no.y = anterior?.y ?? calculada?.y ?? 40;
        }

        // Aresta só entra se as duas pontas existirem (evita vínculo órfão na tela).
        const existentes = new Set(novos.map((no) => no.chave));
        const novasArestas: ArestaMapa[] = [];
        const ligar = (de: string, para: string) => {
            if (de === para || !existentes.has(de) || !existentes.has(para)) return;
            if (novasArestas.some((aresta) => aresta.de === de && aresta.para === para)) return;
            novasArestas.push({ de, para });
        };
        for (const unidade of unidades) {
            if (unidade.tipoid) ligar(chave('tipo_uc', unidade.tipoid), chave('unidade', unidade.id));
        }
        for (const ementa of ementas) {
            for (const id of ementa.unidadecurricularids) {
                ligar(chave('unidade', id), chave('ementa', ementa.id));
            }
        }
        for (const elemento of elementos) {
            for (const id of elemento.ementaids) {
                ligar(chave('ementa', id), chave('elemento', elemento.id));
            }
            for (const id of elemento.competenciaids) {
                ligar(chave('elemento', elemento.id), chave('competencia', id));
            }
        }

        nos = novos;
        arestas = novasArestas;
        inicial = snapshot();

        const atual = selecao;
        if (atual?.tipo === 'no' && !nos.some((no) => no.chave === atual.chave)) {
            selecao = null;
        } else if (atual?.tipo === 'aresta'
            && !arestas.some((aresta) => aresta.de === atual.de && aresta.para === atual.para)) {
            selecao = null;
        }
    }

    function recusar(chaves: string[]): void {
        recusados = chaves;
        if (tempoRecusa) clearTimeout(tempoRecusa);
        tempoRecusa = setTimeout(() => {
            recusados = [];
        }, 1400);
    }

    /** Cria a aresta respeitando as regras de cardinalidade do currículo. */
    function ligar(deChave: string, paraChave: string): void {
        const de = porChave(deChave);
        const para = porChave(paraChave);
        if (!de || !para || de.chave === para.chave) return;

        const par = arestaCanonica(de.entidade, para.entidade);
        if (par?.de === 'tipo_uc') {
            recusar([de.chave, para.chave]);
            aviso = 'O tipo da unidade didática é escolhido nas propriedades da unidade e é criado automaticamente ao salvar.';
            return;
        }
        if (!par) {
            recusar([de.chave, para.chave]);
            aviso = `O currículo não liga ${ROTULO_ENTIDADE[de.entidade].toLowerCase()} a `
                + `${ROTULO_ENTIDADE[para.entidade].toLowerCase()}.`;
            return;
        }

        const origem = de.entidade === par.de ? de.chave : para.chave;
        const destino = de.entidade === par.de ? para.chave : de.chave;
        if (arestas.some((aresta) => aresta.de === origem && aresta.para === destino)) {
            recusar([origem, destino]);
            aviso = 'Este vínculo já existe no mapa.';
            return;
        }

        arestas = [...arestas, { de: origem, para: destino }];
        aviso = `Vínculo criado: ${nomeDe(origem)} → ${nomeDe(destino)}.`;
    }

    function desligar(aresta: ArestaMapa): void {
        arestas = arestas.filter((item) => !(item.de === aresta.de && item.para === aresta.para));
        aviso = `Vínculo ${nomeDe(aresta.de)} → ${nomeDe(aresta.para)} removido. `
            + 'Use Salvar estrutura para gravar a mudança.';
    }

    function moverNo(chave: string, x: number, y: number): void {
        const no = porChave(chave);
        if (!no) return;
        no.x = Math.round(x);
        no.y = Math.round(y);
    }

    function alterarCampo(chave: string, campo: 'nome' | 'descricao' | 'codigo', valor: string): void {
        const no = porChave(chave);
        if (!no) return;
        no[campo] = valor;
        // O rótulo do nó é o Título (§6): o nome exibido no card acompanha o
        // Título digitado, sem um segundo campo para o mesmo valor.
        if (campo === 'codigo') no.nome = valor;
    }

    /** Categoria da unidade: o tipo é criado automaticamente na gravação. */
    function alterarTipo(chave: string, valor: string): void {
        const no = porChave(chave);
        if (!no || no.entidade !== 'unidade') return;
        no.tiponome = valor;
        // A aresta é só desenho: aponta para o nó do tipo quando ele já existe.
        arestas = arestas.filter((aresta) => !(aresta.para === chave
            && porChave(aresta.de)?.entidade === 'tipo_uc'));
        const tipo = nos.find((item) => item.entidade === 'tipo_uc' && item.nome === valor);
        if (tipo) arestas = [...arestas, { de: tipo.chave, para: chave }];
        aviso = tipo
            ? `Tipo da unidade: ${valor}.`
            : `Tipo da unidade: ${valor} — o cadastro é criado ao salvar.`;
    }

    function focar(chave: string): void {
        selecao = { tipo: 'no', chave };
        canvas?.focar(chave);
    }

    /** Cria um nó em rascunho no centro da área visível. */
    function criar(entidade: EntidadeNo): void {
        const centro = canvas?.centroMundo() ?? { x: 40, y: 40 };
        const chave = `rascunho:${++sequenciaRascunho}`;
        nos = [...nos, {
            chave, entidade, id: 0, nome: '', codigo: '', descricao: '', tiponome: '',
            x: centro.x, y: centro.y,
        }];
        selecao = { tipo: 'no', chave };
        aviso = `${ROTULO_ENTIDADE[entidade]} em rascunho: preencha o título e crie os vínculos antes de salvar.`;
    }

    /** Item da paleta solto no canvas: sobre um nó cria vínculo, no fundo posiciona. */
    function soltarItem(chave: string, x: number, y: number, alvo: string | null): void {
        if (alvo) {
            ligar(chave, alvo);
            return;
        }
        moverNo(chave, x, y);
        selecao = { tipo: 'no', chave };
    }

    function organizar(): void {
        const posicoes = layoutHierarquico(
            nos.map((no) => ({ chave: no.chave, entidade: no.entidade, nome: no.nome })),
            NIVEL,
        );
        nos = nos.map((no) => {
            const posicao = posicoes.get(no.chave);
            return posicao ? { ...no, x: posicao.x, y: posicao.y } : no;
        });
        aviso = 'Layout hierárquico aplicado.';
        void tick().then(() => canvas?.centralizar());
    }

    function validar(): string {
        for (const no of pendentes) {
            if (no.entidade === 'unidade' && !no.tiponome?.trim()) {
                return `Selecione o tipo da unidade didática “${no.nome || no.codigo || 'sem título'}”.`;
            }
            if (no.entidade === 'ementa' && entradas(no.chave, 'unidade').length === 0) {
                return `Ligue a ementa “${no.nome}” a ao menos uma unidade didática.`;
            }
            if (no.entidade === 'elemento' && entradas(no.chave, 'ementa').length === 0) {
                return `Ligue o conteúdo curricular “${no.nome}” a ao menos uma ementa.`;
            }
            if (no.entidade === 'elemento' && saidas(no.chave, 'competencia').length === 0) {
                return `Ligue o conteúdo curricular “${no.nome}” a ao menos uma competência.`;
            }
        }
        return '';
    }

    function pedirSalvar(): void {
        if (salvando) return;
        erro = '';
        aviso = '';
        const problema = validar();
        if (problema) {
            erro = problema;
            return;
        }
        if (pendentes.length === 0) {
            aviso = 'Nada para salvar: o mapa já está gravado.';
            return;
        }
        confirmacao = { tipo: 'salvar' };
    }

    /**
     * Ids dos vínculos já gravados, na direção em que o nó os salva (a
     * competência é o único vínculo que sai do nó; os demais chegam nele).
     */
    function idsDosVinculos(chave: string, entidade: EntidadeNo, ids: Map<string, number>): number[] {
        const chaves = entidade === 'competencia' ? saidas(chave, entidade) : entradas(chave, entidade);
        return chaves
            .map((vinculo) => ids.get(vinculo))
            .filter((id): id is number => typeof id === 'number' && id > 0);
    }

    /** Grava os nós novos/alterados na ordem do currículo, com o mesmo unidade_salvar. */
    async function salvarEstrutura(): Promise<void> {
        confirmacao = null;
        salvando = true;
        erro = '';
        aviso = '';

        const ids = new Map<string, number>();
        for (const no of nos) {
            if (no.id > 0) ids.set(no.chave, no.id);
        }
        // Rascunho → chave definitiva (`entidade:id`), para manter a seleção.
        const novasChaves = new Map<string, string>();
        let gravados = 0;

        for (const entidade of ORDEM_SALVAR) {
            const fila = nos.filter((no) => no.entidade === entidade && alterado(no));
            for (const no of fila) {
                const dados: Record<string, unknown> = {
                    name: no.nome.trim(),
                    title: no.codigo.trim(),
                    description: no.descricao.trim(),
                };
                if (no.id > 0) dados.id = no.id;
                if (entidade === 'unidade') {
                    // O serviço cria/reaproveita o tipo pelo nome (`tipo_por_nome`),
                    // como no formulário em etapas.
                    dados.tiponome = no.tiponome ?? '';
                } else if (entidade === 'ementa') {
                    dados.unidadecurricularids = idsDosVinculos(no.chave, 'unidade', ids);
                } else if (entidade === 'elemento') {
                    dados.ementaids = idsDosVinculos(no.chave, 'ementa', ids);
                    dados.competenciaids = idsDosVinculos(no.chave, 'competencia', ids);
                }

                const resposta = await operationApi<{ id: number }>(
                    config.apiUrl, config.sesskey, 'unidade_salvar', { ...dados, entidade },
                );
                if (!resposta.ok) {
                    salvando = false;
                    erro = `Não foi possível salvar ${ROTULO_ENTIDADE[entidade].toLowerCase()} `
                        + `“${no.nome || 'sem nome'}”: ${resposta.error}`;
                    return;
                }
                ids.set(no.chave, resposta.id);
                no.id = resposta.id;
                novasChaves.set(no.chave, `${entidade}:${resposta.id}`);
                gravados++;
            }
        }

        salvando = false;
        await carregar();

        const atual = selecao;
        if (atual?.tipo === 'no') {
            const nova = novasChaves.get(atual.chave);
            selecao = nova && porChave(nova) ? { tipo: 'no', chave: nova } : porChave(atual.chave) ? atual : null;
        }

        aoSalvo(gravados === 1
            ? 'Design: 1 item do mapa curricular gravado.'
            : `Design: ${gravados} itens do mapa curricular gravados.`);
        aviso = 'Estrutura gravada. Os títulos novos já aparecem no mapa.';
    }

    function descartarNo(chave: string): void {
        const no = porChave(chave);
        arestas = arestas.filter((aresta) => aresta.de !== chave && aresta.para !== chave);
        nos = nos.filter((item) => item.chave !== chave);
        if (selecao?.tipo === 'no' && selecao.chave === chave) selecao = null;
        if (selecao?.tipo === 'aresta' && (selecao.de === chave || selecao.para === chave)) selecao = null;
        if (no) aviso = `Rascunho de ${ROTULO_ENTIDADE[no.entidade].toLowerCase()} descartado.`;
    }

    /** Excluir rascunho é imediato; registro gravado pede confirmação. */
    function excluir(chave: string): void {
        const no = porChave(chave);
        if (!no) return;
        erro = '';
        if (no.entidade === 'competencia') {
            erro = 'Competências são excluídas no fluxo Competências e perfis.';
            return;
        }
        if (no.entidade === 'tipo_uc') {
            erro = 'O tipo de unidade didática é criado automaticamente pelas quatro categorias e não é excluído pelo mapa.';
            return;
        }
        if (no.id === 0) {
            descartarNo(chave);
            return;
        }
        confirmacao = { tipo: 'excluir', chave };
    }

    function excluirSelecao(atual: SelecaoMapa): void {
        if (atual.tipo === 'no') {
            excluir(atual.chave);
            return;
        }
        desligar({ de: atual.de, para: atual.para });
    }

    async function excluirConfirmado(): Promise<void> {
        const atual = confirmacao;
        if (!atual || atual.tipo !== 'excluir') return;
        confirmacao = null;
        const no = porChave(atual.chave);
        if (!no) return;

        excluindo = true;
        erro = '';
        const resposta = await operationApi(config.apiUrl, config.sesskey, 'unidade_excluir', {
            entidade: no.entidade,
            id: no.id,
        });
        excluindo = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }

        selecao = null;
        await carregar();
        aoSalvo(`${ROTULO_ENTIDADE[no.entidade]} excluído pelo mapa.`);
        aviso = 'Registro excluído e vínculos limpos.';
    }

    function trocarVista(nova: VistaDesign): void {
        vista = nova;
        if (nova === 'mapa') void tick().then(() => canvas?.centralizar());
    }

    /**
     * Atalhos do mapa: Ctrl/Cmd+S grava, Delete remove o item selecionado e Esc
     * limpa a seleção. O Esc é capturado antes do drawer porque o mapa só existe
     * na seção Design; com um diálogo aberto, o Esc fecha o diálogo como sempre.
     */
    function atalho(evento: KeyboardEvent): void {
        if (evento.ctrlKey || evento.metaKey) {
            if (evento.key.toLowerCase() !== 's') return;
            evento.preventDefault();
            pedirSalvar();
            return;
        }
        if (confirmacao || document.querySelector('dialog[open]')) return;
        const alvo = evento.target;
        if (alvo instanceof Element && alvo.closest('input, textarea, select, [contenteditable="true"]')) return;
        if (evento.key === 'Escape') {
            if (!selecao) return;
            evento.preventDefault();
            evento.stopPropagation();
            selecao = null;
            return;
        }
        if ((evento.key === 'Delete' || evento.key === 'Backspace') && selecao) {
            evento.preventDefault();
            excluirSelecao(selecao);
        }
    }

    /** Texto dos vínculos na lista alternativa (a11y e mobile). */
    function descricaoVinculos(no: NoMapa): string {
        const partes = [
            ...arestas.filter((aresta) => aresta.para === no.chave).map((aresta) => `← ${nomeDe(aresta.de)}`),
            ...arestas.filter((aresta) => aresta.de === no.chave).map((aresta) => `→ ${nomeDe(aresta.para)}`),
        ];
        return partes.length > 0 ? `Vínculos: ${partes.join(' · ')}.` : '';
    }
</script>

<svelte:window onkeydowncapture={atalho} />

<div class="gs-mapa">
    <div class="gs-mapa-barra">
        <div class="gs-mapa-acoes">
            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                disabled={salvando || excluindo || pendentes.length === 0} aria-busy={salvando}
                onclick={pedirSalvar}>
                {salvando ? 'Salvando…' : 'Salvar estrutura'}
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={organizar}>
                Organizar
            </button>
            <div class="gs-mapa-vistas" role="group" aria-label="Vista do design">
                {#each VISTAS as item (item.valor)}
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                        class:sys-botao-primario={vista === item.valor}
                        aria-pressed={vista === item.valor}
                        onclick={() => trocarVista(item.valor)}>
                        {item.rotulo}
                    </button>
                {/each}
            </div>
        </div>
        <p class="sys-muted gs-mapa-status" role="status">{status}</p>
    </div>

    <p class="sys-muted gs-mapa-dica" id="gs-mapa-dica">
        Arraste o fundo para navegar e use a roda do mouse para o zoom; os controles no canto
        inferior esquerdo aproximam, ajustam à tela e travam a edição do mapa. A alça à direita do
        nó cria vínculos. Teclado: Tab percorre os nós, Enter abre as propriedades, Delete remove o
        item selecionado e Esc limpa a seleção.
    </p>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    <p class="sys-muted gs-mapa-aviso" role="status">{aviso}</p>

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando o mapa curricular…</p>
    {:else if vista === 'delineamento'}
        <div class="gs-delineamento">
            <h3 class="gs-delineamento-titulo">Delineamento da unidade didática</h3>
            {#if unidadesDisponiveis.length === 0}
                <p class="sys-vazio">
                    Nenhuma unidade didática cadastrada. Crie uma unidade na paleta do mapa para
                    montar o delineamento.
                </p>
            {:else}
                <label class="sys-label" for="gs-delineamento-unidade">Unidade didática</label>
                <select id="gs-delineamento-unidade" class="sys-selecao"
                    value={unidadeDelineamento?.id ?? 0}
                    onchange={(evento) => (unidadeDelineada = Number(evento.currentTarget.value))}>
                    {#each unidadesDisponiveis as unidade (unidade.chave)}
                        <option value={unidade.id}>
                            {unidade.nome || 'Sem nome'} — {unidade.codigo}
                        </option>
                    {/each}
                </select>

                {#if unidadeDelineamento}
                    <article class="gs-delineamento-doc"
                        aria-label="Delineamento da unidade didática">
                        <table class="sys-tabela gs-delineamento-tabela">
                            <caption>Identificação</caption>
                            <tbody>
                                <tr>
                                    <th scope="row">Unidade didática:</th>
                                    <td>{unidadeDelineamento.nome || SEM_DATA}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Descrição (unidade didática):</th>
                                    <td>{unidadeDelineamento.descricao || SEM_DATA}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Tipo de unidade didática:</th>
                                    <td>{unidadeDelineamento.tiponome || SEM_DATA}</td>
                                </tr>
                                <tr>
                                    <th scope="row">Sigla:</th>
                                    <td>{siglaDelineamento || SEM_DATA}</td>
                                </tr>
                            </tbody>
                        </table>

                        <!-- Cada ementa leva os seus conteúdos logo abaixo dela, como no
                             documento modelo: a leitura não separa o conteúdo da ementa
                             que o agrupa. -->
                        {#each ementasDelineamento as ementa, indice (indice)}
                            <section class="gs-delineamento-ementa"
                                aria-labelledby={`gs-delineamento-ementa-${indice}`}>
                                <table class="sys-tabela gs-delineamento-tabela">
                                    <tbody>
                                        <tr>
                                            <th scope="row">Ementa:</th>
                                            <td id={`gs-delineamento-ementa-${indice}`}>{ementa.nome}</td>
                                            <th scope="row">Descrição (ementa)</th>
                                            <td>{ementa.descricao}</td>
                                        </tr>
                                    </tbody>
                                </table>

                                <table class="sys-tabela gs-delineamento-tabela">
                                    <caption>Conteúdos curriculares</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Conteúdo curricular</th>
                                            <th scope="col">Descrição (conteúdo curricular)</th>
                                            <th scope="col">Tipo de conteúdo</th>
                                            <th scope="col">Natureza do conteúdo</th>
                                            <th scope="col">Competências relacionadas</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each ementa.conteudos as conteudo, sequencia (sequencia)}
                                            <tr>
                                                <td>{conteudo.nome}</td>
                                                <td>{conteudo.descricao}</td>
                                                <td>{conteudo.tipo}</td>
                                                <td>{conteudo.natureza}</td>
                                                <td>{conteudo.competencias}</td>
                                            </tr>
                                        {:else}
                                            <tr>
                                                <td colspan="5" class="sys-muted">
                                                    Nenhum conteúdo curricular vinculado a esta ementa.
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </section>
                        {:else}
                            <p class="sys-muted">Nenhuma ementa vinculada à unidade didática.</p>
                        {/each}
                    </article>
                {/if}
            {/if}
        </div>
    {:else}
        <div class="gs-mapa-filtro">
            <MultiSelect rotulo="Unidades didáticas no canvas"
                opcoes={opcoesUnidades}
                bind:selecionados={unidadesCanvas}
                textoVazio="Nenhuma unidade didática cadastrada." />
            <p class="sys-muted">
                Selecione uma ou mais unidades para exibir só o ramo delas no canvas. Sem seleção,
                todas as unidades aparecem.
            </p>
        </div>

        <div class="gs-mapa-grade">
            <PaletaMapa nos={nosVisiveis} ordem={ORDEM_ENTIDADES} rotulos={ROTULO_ENTIDADE}
                criaveis={CRIAVEIS} dica="Arraste um item para o canvas para posicioná-lo — ou solte sobre outro nó para criar o vínculo. Os tipos de unidade são criados automaticamente pelas quatro categorias; competências vêm do fluxo Competências e perfis."
                aoFocar={focar} aoCriar={(entidade) => criar(entidade as EntidadeNo)} />

            {#if vista === 'mapa'}
                <CanvasGrafo bind:this={canvas} nos={nosVisiveis} arestas={arestasVisiveis}
                    {selecao} {recusados}
                    tiposNo={TIPOS_NO} validarConexao={validarConexao} rotulo="Mapa curricular"
                    descricaoId="gs-mapa-dica" vazio="O mapa está vazio. Crie uma unidade didática na paleta para começar o currículo."
                    aoSelecionar={(nova) => (selecao = nova)} aoMoverNo={moverNo}
                    aoLigar={ligar} aoSoltarItem={soltarItem} />
            {:else}
                <div class="gs-mapa-lista" role="group" aria-label="Lista do currículo">
                    {#each ORDEM_ENTIDADES as entidade (entidade)}
                        {@const itens = nosVisiveis.filter((no) => no.entidade === entidade)}
                        {#if itens.length > 0}
                            <section class="gs-mapa-lista-grupo"
                                aria-labelledby={`gs-lista-${entidade}`}>
                                <h3 class="gs-mapa-lista-titulo" id={`gs-lista-${entidade}`}>
                                    {ROTULO_ENTIDADE[entidade]}
                                </h3>
                                <ul class="gs-mapa-lista-itens">
                                    {#each itens as no (no.chave)}
                                        <li>
                                            <button type="button" class="gs-mapa-lista-no"
                                                class:gs-mapa-lista-ativo={selecao?.tipo === 'no'
                                                    && selecao.chave === no.chave}
                                                aria-pressed={selecao?.tipo === 'no'
                                                    && selecao.chave === no.chave}
                                                onclick={() => focar(no.chave)}>
                                                <strong>{no.nome || 'Sem nome'}</strong>
                                                <span class="sys-muted">{no.codigo || 'rascunho'}</span>
                                            </button>
                                            {#if descricaoVinculos(no)}
                                                <p class="sys-muted gs-mapa-lista-vinculos">
                                                    {descricaoVinculos(no)}
                                                </p>
                                            {/if}
                                        </li>
                                    {/each}
                                </ul>
                            </section>
                        {/if}
                    {/each}
                    {#if nosVisiveis.length === 0}
                        <p class="sys-vazio">
                            Nenhum item para as unidades selecionadas. Ajuste o filtro ou crie uma
                            unidade didática na paleta.
                        </p>
                    {/if}
                </div>
            {/if}

            <PropriedadesNo no={noSelecionado} nos={nosVisiveis} arestas={arestasVisiveis}
                aoCampo={alterarCampo} aoTipo={alterarTipo} aoLigar={ligar} aoDesligar={desligar}
                aoExcluir={excluir} aoFocar={focar} aoFechar={() => (selecao = null)} />
        </div>
    {/if}
</div>

{#if confirmacao?.tipo === 'salvar'}
    <DialogoConfirmacao aberto={true} titulo="Salvar estrutura do mapa"
        mensagem={mensagemConfirmacao} textoConfirmar="Salvar"
        aoConfirmar={salvarEstrutura} aoCancelar={() => (confirmacao = null)} />
{:else if confirmacao}
    <DialogoConfirmacao aberto={true} titulo="Excluir registro"
        mensagem={mensagemConfirmacao} textoConfirmar="Excluir"
        aoConfirmar={excluirConfirmado} aoCancelar={() => (confirmacao = null)} />
{/if}

<style>
    .gs-mapa {
        display: grid;
        gap: 0.45rem;
        min-width: 0;
    }
    .gs-mapa-filtro {
        display: grid;
        gap: 0.3rem;
        max-width: 32rem;
    }
    .gs-mapa-filtro p {
        margin: 0;
        font-size: 0.72rem;
    }
    .gs-mapa-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.4rem;
    }
    .gs-mapa-acoes,
    .gs-mapa-vistas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    .gs-delineamento {
        display: grid;
        gap: 0.6rem;
        max-width: 62rem;
        min-width: 0;
    }
    .gs-delineamento-titulo {
        margin: 0;
        font-size: 0.95rem;
    }
    .gs-delineamento-doc {
        display: grid;
        gap: 0.6rem;
        padding: 0.9rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
    }
    .gs-delineamento-ementa {
        display: grid;
        gap: 0.45rem;
        padding-top: 0.3rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-delineamento-tabela caption {
        caption-side: top;
        padding: 0 0 0.3rem;
        color: var(--sys-muted);
        font-size: 0.72rem;
        font-weight: 700;
        text-align: left;
    }
    .gs-delineamento-tabela th[scope='row'] {
        width: 14rem;
        text-align: left;
    }
    .gs-delineamento-tabela td {
        vertical-align: top;
    }
    .gs-mapa-status,
    .gs-mapa-dica {
        margin: 0;
        font-size: 0.72rem;
    }
    .gs-mapa-aviso {
        min-height: 1.1rem;
        margin: 0;
        font-size: 0.76rem;
    }
    .gs-mapa-grade {
        display: grid;
        grid-template-columns: 12.5rem minmax(0, 1fr) 16rem;
        gap: 0.6rem;
        align-items: start;
        min-width: 0;
    }
    .gs-mapa-lista {
        display: grid;
        gap: 0.6rem;
        align-content: start;
        max-height: 34rem;
        overflow: auto;
        padding: 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
    }
    .gs-mapa-lista-grupo {
        display: grid;
        gap: 0.25rem;
    }
    .gs-mapa-lista-titulo {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--sys-muted);
        margin: 0;
    }
    .gs-mapa-lista-itens {
        display: grid;
        gap: 0.3rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-mapa-lista-no {
        display: flex;
        width: 100%;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.3rem;
        padding: 0.3rem 0.45rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        color: inherit;
        font: inherit;
        font-size: 0.8rem;
        text-align: left;
        cursor: pointer;
    }
    .gs-mapa-lista-no:focus-visible {
        outline: 2px solid var(--color-primary);
        outline-offset: 1px;
    }
    .gs-mapa-lista-ativo {
        border-color: var(--color-primary);
        background: var(--color-base-200);
    }
    .gs-mapa-lista-vinculos {
        margin: 0.15rem 0 0;
        font-size: 0.7rem;
    }
    @media (max-width: 1100px) {
        .gs-mapa-grade {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-mapa-lista {
            max-height: 20rem;
        }
    }
</style>
