<script lang="ts">
    // Design de currículo: mapa interativo (canvas) no lugar dos formulários em
    // etapas. O grafo é uma UI sobre as APIs existentes (`curriculo_listar`,
    // `curriculo_salvar`, `curriculo_vinculos_salvar` e
    // `curriculo_prerequisitos_salvar`), com o mesmo contrato de gravação,
    // confirmação e auditoria do formulário (AGENTS.md §16). Sem backend novo.
    import { onMount, tick } from 'svelte';
    import type { NodeTypes } from '@xyflow/svelte';
    import { operationApi } from '../lib/api';
    import { paraInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import CanvasGrafo from './mapa/CanvasGrafo.svelte';
    import PaletaMapa from './mapa/PaletaMapa.svelte';
    import { layoutHierarquico } from './mapa/layoutHierarquico';
    import MatrizCurricular from './mapa/curriculo/MatrizCurricular.svelte';
    // Vista do documento modelo (`modeloDesignCurriculo.odt`): seleciona um
    // currículo cadastrado e mostra a estrutura na ordem do modelo.
    import ModeloCurriculo from './ModeloCurriculo.svelte';
    import {
        ORDEM_ENTIDADES,
        ROTULO_ENTIDADE,
        arestaCanonica,
        criaCiclo,
        paiUnico,
        type EntidadeCurriculoMapa,
        type NoCurriculoMapa,
    } from './mapa/curriculo/tipos';
    import NoCurriculoCard from './mapa/curriculo/NoCurriculoCard.svelte';
    import PropriedadesCurriculo from './mapa/curriculo/PropriedadesCurriculo.svelte';
    import type { ArestaMapa, SelecaoMapa } from './mapa/tipos';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        AvaliacaoCurriculo,
        Curriculo,
        CursoMoodle,
        TipoAvaliacaoCurriculo,
        TipoModuloCurriculo,
        TipoPeriodoCurriculo,
        UnidadeCurricular,
        VinculoCurriculo,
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
    type DadosMapa = {
        modulos: TipoModuloCurriculo[];
        periodos: TipoPeriodoCurriculo[];
        campos: OpcaoCampo[];
        avaliacaotipos: TipoAvaliacaoCurriculo[];
        curriculos: Curriculo[];
        vinculos: VinculoCurriculo[];
        avaliacoes: AvaliacaoCurriculo[];
        unidades: UnidadeCurricular[];
        cursos: CursoMoodle[];
    };

    /** Campo curricular do vínculo, no seletor do painel de propriedades. */
    type OpcaoCampo = { id: number; title: string };

    const TIPOS_NO: NodeTypes = { curriculo: NoCurriculoCard };
    const CRIAVEIS: EntidadeCurriculoMapa[] = ['curriculo', 'vinculo', 'modulo', 'periodo', 'avaliacao', 'avaliacao_tipo'];
    const NIVEIS: Record<string, number> = {
        curriculo: 0, vinculo: 1, modulo: 2, periodo: 2, avaliacao: 2, avaliacao_tipo: 3,
    };

    let nos = $state<NoCurriculoMapa[]>([]);
    let arestas = $state<ArestaMapa[]>([]);
    // Assinatura de cada nó logo depois de carregar/gravar: é o que define o que
    // ainda está pendente no mapa.
    let inicial = $state<Record<string, string>>({});
    let selecao = $state<SelecaoMapa | null>(null);
    let recusados = $state<string[]>([]);
    // O Design abre no modelo do currículo (a estrutura pedida pelo documento
    // modelo); o Mapa continua sendo o editor da estrutura.
    let vista = $state<'modelo' | 'mapa' | 'lista' | 'matriz'>('modelo');
    let carregando = $state(true);
    let salvando = $state(false);
    let excluindo = $state(false);
    let erro = $state('');
    let aviso = $state('');
    let confirmacao = $state<Confirmacao | null>(null);
    let canvas: ControleMapa | undefined = $state();
    let sequenciaRascunho = 0;
    let tempoRecusa: ReturnType<typeof setTimeout> | undefined;
    let unidades = $state<UnidadeCurricular[]>([]);
    let cursos = $state<CursoMoodle[]>([]);
    let campos = $state<OpcaoCampo[]>([]);
    // Pré-requisitos gravados, por `curriculoid:unidadecurricularid`: só as
    // mudanças reais são reenviadas a `curriculo_prerequisitos_salvar`.
    let prerequisitosIniciais = new Map<string, string>();
    // Currículo gravado de cada vínculo: mudar de currículo exige excluir e
    // criar de novo, porque a API reconcilia os vínculos por currículo.
    let curriculoInicial = new Map<string, string>();

    let noSelecionado = $derived.by(() => {
        const atual = selecao;
        return atual && atual.tipo === 'no' ? porChave(atual.chave) ?? null : null;
    });
    let pendentes = $derived(nos.filter((no) => alterado(no)));
    let status = $derived(
        `${nos.length} nó(s) · ${arestas.length} vínculo(s) · ${pendentes.length} pendência(s) para salvar.`,
    );

    // Currículos exibidos no canvas (vazio = todos), como no Design de unidade.
    // O filtro não altera o grafo: escolhe o ramo do currículo — ele, os vínculos
    // e o que pende deles (módulo, período, avaliação e modalidade de avaliação).
    let curriculosCanvas = $state<number[]>([]);
    let opcoesCurriculos = $derived(nos
        .filter((no) => no.entidade === 'curriculo' && no.id > 0)
        .map((no) => ({ id: no.id, nome: no.nome || no.codigo || 'Sem nome' })));

    let chavesVisiveis = $derived.by((): Set<string> | null => {
        if (curriculosCanvas.length === 0) return null;
        const visiveis = new Set<string>();
        const fila = nos
            .filter((no) => no.entidade === 'curriculo' && curriculosCanvas.includes(no.id))
            .map((no) => no.chave);
        fila.forEach((chave) => visiveis.add(chave));
        // Percurso nos dois sentidos: a avaliação aponta para o vínculo, então só
        // descendo pelas arestas ela ficaria de fora do ramo.
        for (let indice = 0; indice < fila.length; indice++) {
            for (const aresta of arestas) {
                for (const [origem, destino] of [[aresta.de, aresta.para], [aresta.para, aresta.de]]) {
                    if (origem !== fila[indice] || visiveis.has(destino)) continue;
                    // Não atravessa outro currículo: o ramo é o do selecionado.
                    if (porChave(destino)?.entidade === 'curriculo') continue;
                    visiveis.add(destino);
                    fila.push(destino);
                }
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
    let arestasVisiveis = $derived(arestas.filter((aresta) => visivelNoCanvas(aresta.de)
        && visivelNoCanvas(aresta.para)));

    // Um nó que sai do filtro perde a seleção: o painel não edita o que não aparece.
    $effect(() => {
        if (chavesVisiveis === null) return;
        if (selecao?.tipo === 'no' && !visivelNoCanvas(selecao.chave)) selecao = null;
        if (selecao?.tipo === 'aresta'
            && (!visivelNoCanvas(selecao.de) || !visivelNoCanvas(selecao.para))) selecao = null;
    });
    let mensagemConfirmacao = $derived.by(() => {
        const atual = confirmacao;
        if (!atual) return '';
        if (atual.tipo === 'salvar') {
            return `Gravar ${pendentes.length} alteração(ões) do mapa? A gravação usa os mesmos serviços do `
                + 'formulário e fica registrada na auditoria.';
        }
        const no = porChave(atual.chave);
        return `Excluir ${(ROTULO_ENTIDADE[no?.entidade ?? 'curriculo']).toLowerCase()} `
            + `“${no?.nome || 'sem nome'}”? Os vínculos em cascata são limpos e a exclusão entra na auditoria.`;
    });

    onMount(async () => {
        await carregar();
        await tick();
        canvas?.centralizar();
    });
    onMount(() => () => {
        if (tempoRecusa) clearTimeout(tempoRecusa);
    });

    function porChave(chave: string): NoCurriculoMapa | undefined {
        return nos.find((no) => no.chave === chave);
    }

    function nomeDe(chave: string): string {
        return porChave(chave)?.nome || 'sem nome';
    }

    function entradaDe(chave: string, entidade: EntidadeCurriculoMapa): string {
        return arestas.find((aresta) => aresta.para === chave && porChave(aresta.de)?.entidade === entidade)?.de ?? '';
    }

    function entradas(chave: string, entidade: EntidadeCurriculoMapa): string[] {
        return arestas
            .filter((aresta) => aresta.para === chave && porChave(aresta.de)?.entidade === entidade)
            .map((aresta) => aresta.de);
    }

    function saidas(chave: string, entidade: EntidadeCurriculoMapa): string[] {
        return arestas
            .filter((aresta) => aresta.de === chave && porChave(aresta.para)?.entidade === entidade)
            .map((aresta) => aresta.para);
    }

    /** Identidade da unidade didática de um vínculo (0 quando rascunho). */
    function unidadeDe(chave: string): number {
        return porChave(chave)?.unidadecurricularid ?? 0;
    }

    function assinatura(no: NoCurriculoMapa): string {
        const base = {
            nome: no.nome,
            codigo: no.codigo,

            cargahoraria: no.cargahoraria ?? '',
            campoid: no.campoid ?? 0,
            unidade: no.unidadecurricularid ?? 0,
            cursos: [...(no.courseids ?? [])].sort(),
            datainicio: no.datainicio ?? '',
        };
        if (no.entidade === 'vinculo') {
            return JSON.stringify({
                ...base,
                curriculo: entradaDe(no.chave, 'curriculo'),
                modulos: entradas(no.chave, 'modulo').sort(),
                periodos: entradas(no.chave, 'periodo').sort(),
                prerequisitos: entradas(no.chave, 'vinculo').map(unidadeDe).sort(),
            });
        }
        if (no.entidade === 'avaliacao') {
            return JSON.stringify({
                ...base,
                unidades: saidas(no.chave, 'vinculo').map(unidadeDe).sort(),
                tipos: saidas(no.chave, 'avaliacao_tipo').sort(),
                orfaos: [...(no.unidadesorfaos ?? [])].sort(),
            });
        }
        return JSON.stringify(base);
    }

    function snapshot(): Record<string, string> {
        const saida: Record<string, string> = {};
        for (const no of nos) {
            saida[no.chave] = assinatura(no);
        }
        return saida;
    }

    function alterado(no: NoCurriculoMapa): boolean {
        return no.id === 0 || inicial[no.chave] !== assinatura(no);
    }

    /** Converte o timestamp da data de início para o valor de <input type="date">. */
    async function carregar(): Promise<void> {
        carregando = true;
        const lista = await operationApi<DadosMapa>(config.apiUrl, config.sesskey, 'curriculo_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        unidades = lista.unidades;
        cursos = lista.cursos;
        campos = lista.campos ?? [];
        montarMapa(lista);
        carregando = false;
    }

    /** Monta nós e arestas a partir das listas, preservando as posições já ajustadas. */
    function montarMapa(dados: DadosMapa): void {
        const posicoes = new Map(nos.map((no) => [`${no.entidade}:${no.id}`, { x: no.x, y: no.y }]));
        const chave = (entidade: EntidadeCurriculoMapa, id: number) => `${entidade}:${id}`;
        const codigosUnidades = new Map(dados.unidades.map((unidade) => [unidade.id, unidade.title]));
        const novos: NoCurriculoMapa[] = [];

        for (const curriculo of dados.curriculos) {
            novos.push({
                chave: chave('curriculo', curriculo.id), entidade: 'curriculo', id: curriculo.id,
                nome: curriculo.name, codigo: curriculo.title, descricao: curriculo.description ?? '',
                datainicio: paraInputData(curriculo.datainicio), x: 0, y: 0,
            });
        }
        for (const modulo of dados.modulos) {
            novos.push({
                chave: chave('modulo', modulo.id), entidade: 'modulo', id: modulo.id,
                nome: modulo.name, codigo: modulo.title, descricao: modulo.description ?? '', x: 0, y: 0,
            });
        }
        for (const periodo of dados.periodos) {
            novos.push({
                chave: chave('periodo', periodo.id), entidade: 'periodo', id: periodo.id,
                nome: periodo.name, codigo: periodo.title, descricao: periodo.description ?? '', x: 0, y: 0,
            });
        }
        for (const tipo of dados.avaliacaotipos) {
            novos.push({
                chave: chave('avaliacao_tipo', tipo.id), entidade: 'avaliacao_tipo', id: tipo.id,
                nome: tipo.name, codigo: tipo.title, descricao: tipo.description ?? '', x: 0, y: 0,
            });
        }
        for (const vinculo of dados.vinculos) {
            novos.push({
                chave: chave('vinculo', vinculo.id), entidade: 'vinculo', id: vinculo.id,
                nome: vinculo.unidadecurricularnome,
                codigo: codigosUnidades.get(vinculo.unidadecurricularid) ?? '',
                descricao: '', x: 0, y: 0,
                unidadecurricularid: vinculo.unidadecurricularid,
                cargahoraria: String(vinculo.cargahoraria),
                campoid: vinculo.campoid || 0,
                courseids: [...vinculo.courseids],
            });
        }
        // Unidades usadas por algum vínculo: avaliação que aponta para fora do
        // mapa preserva essas unidades ao salvar.
        const unidadesVinculadas = new Set(dados.vinculos.map((vinculo) => vinculo.unidadecurricularid));
        for (const avaliacao of dados.avaliacoes) {
            novos.push({
                chave: chave('avaliacao', avaliacao.id), entidade: 'avaliacao', id: avaliacao.id,
                nome: avaliacao.name, codigo: avaliacao.title, descricao: avaliacao.description ?? '', x: 0, y: 0,
                quizids: [...avaliacao.quizids],
                unidadesorfaos: avaliacao.unidadecurricularids.filter((id) => !unidadesVinculadas.has(id)),
            });
        }

        const calculadas = layoutHierarquico(novos, NIVEIS);
        for (const no of novos) {
            const anterior = posicoes.get(`${no.entidade}:${no.id}`);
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
        // A mesma unidade pode estar em currículos diferentes: o pré-requisito
        // é procurado no currículo do vínculo, e a avaliação (que guarda unidades,
        // não vínculos) cobre todos os vínculos daquela unidade.
        const vinculoDaUnidade = new Map<string, string>();
        const vinculosDaUnidade = new Map<number, string[]>();
        for (const vinculo of dados.vinculos) {
            const noVinculo = chave('vinculo', vinculo.id);
            vinculoDaUnidade.set(`${vinculo.curriculoid}:${vinculo.unidadecurricularid}`, noVinculo);
            const lista = vinculosDaUnidade.get(vinculo.unidadecurricularid) ?? [];
            lista.push(noVinculo);
            vinculosDaUnidade.set(vinculo.unidadecurricularid, lista);
            ligar(chave('curriculo', vinculo.curriculoid), noVinculo);
            if (vinculo.modulotipoid) ligar(noVinculo, chave('modulo', vinculo.modulotipoid));
            if (vinculo.periodotipoid) ligar(noVinculo, chave('periodo', vinculo.periodotipoid));
        }
        for (const vinculo of dados.vinculos) {
            const noVinculo = chave('vinculo', vinculo.id);
            for (const prerequisito of vinculo.prerequisitoids) {
                const origem = vinculoDaUnidade.get(`${vinculo.curriculoid}:${prerequisito}`);
                if (origem) ligar(origem, noVinculo);
            }
        }
        for (const avaliacao of dados.avaliacoes) {
            const noAvaliacao = chave('avaliacao', avaliacao.id);
            for (const unidadeid of avaliacao.unidadecurricularids) {
                for (const vinculo of vinculosDaUnidade.get(unidadeid) ?? []) {
                    ligar(noAvaliacao, vinculo);
                }
            }
            for (const tipoid of avaliacao.avaliacaotipoids) {
                ligar(noAvaliacao, chave('avaliacao_tipo', tipoid));
            }
        }

        prerequisitosIniciais = new Map(dados.vinculos.map((vinculo) => [
            `${vinculo.curriculoid}:${vinculo.unidadecurricularid}`,
            JSON.stringify([...vinculo.prerequisitoids].sort((a, b) => a - b)),
        ]));
        curriculoInicial = new Map(dados.vinculos.map((vinculo) => [
            chave('vinculo', vinculo.id),
            chave('curriculo', vinculo.curriculoid),
        ]));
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

    function recusar(chaves: string[], mensagem: string): void {
        recusados = chaves;
        aviso = mensagem;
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
        if (!par) {
            recusar([de.chave, para.chave], `O currículo não liga ${ROTULO_ENTIDADE[de.entidade].toLowerCase()} `
                + `a ${ROTULO_ENTIDADE[para.entidade].toLowerCase()}.`);
            return;
        }

        const origem = de.entidade === par.de ? de.chave : para.chave;
        const destino = de.entidade === par.de ? para.chave : de.chave;
        if (arestas.some((aresta) => aresta.de === origem && aresta.para === destino)) {
            recusar([origem, destino], 'Este vínculo já existe no mapa.');
            return;
        }

        // Vínculo gravado não troca de currículo: a API reconcilia por currículo
        // e o id pertence ao currículo antigo.
        if (par.de === 'curriculo' && par.para === 'vinculo') {
            const destinoNo = porChave(destino);
            const gravado = curriculoInicial.get(destino);
            if (destinoNo && destinoNo.id > 0 && gravado && gravado !== origem) {
                recusar([origem, destino], 'Unidade já gravada em outro currículo: exclua o vínculo '
                    + 'e crie-o no novo currículo.');
                return;
            }
        }

        // Pré-requisito só entre unidades do mesmo currículo e sem ciclo.
        if (par.de === 'vinculo' && par.para === 'vinculo') {
            const curriculoOrigem = entradaDe(origem, 'curriculo');
            const curriculoDestino = entradaDe(destino, 'curriculo');
            if (!curriculoOrigem || curriculoOrigem !== curriculoDestino) {
                recusar([origem, destino], 'O pré-requisito precisa ser de unidades do mesmo currículo.');
                return;
            }
            const doVinculo = arestas.filter((aresta) => porChave(aresta.de)?.entidade === 'vinculo'
                && porChave(aresta.para)?.entidade === 'vinculo');
            if (criaCiclo(doVinculo, origem, destino)) {
                recusar([origem, destino], 'Este pré-requisito fecharia um ciclo entre as unidades.');
                return;
            }
        }

        // O pai é único nestes pares: o novo vínculo substitui o anterior.
        if (paiUnico(par.de, par.para)) {
            arestas = arestas.filter((aresta) => !(aresta.para === destino
                && porChave(aresta.de)?.entidade === par.de));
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

    function alterarCampo(
        chave: string,
        campo: 'nome' | 'descricao' | 'codigo' | 'cargahoraria' | 'datainicio',
        valor: string,
    ): void {
        const no = porChave(chave);
        if (!no) return;
        no[campo] = valor;
        // O rótulo do nó é o Título (§6): o nome exibido no card acompanha o
        // Título digitado, sem um segundo campo para o mesmo valor.
        if (campo === 'codigo') no.nome = valor;
    }

    /** Trocar a unidade do vínculo atualiza a identificação mostrada no card. */
    function trocarUnidade(chave: string, unidadecurricularid: number): void {
        const no = porChave(chave);
        if (!no) return;
        const unidade = unidades.find((item) => item.id === unidadecurricularid);
        no.unidadecurricularid = unidadecurricularid;
        no.nome = unidade?.name ?? '';
        no.codigo = unidade?.title ?? '';
    }

    function trocarCampoCurricular(chave: string, campoid: number): void {
        const no = porChave(chave);
        if (no) no.campoid = campoid;
    }

    function trocarCursos(chave: string, courseids: number[]): void {
        const no = porChave(chave);
        if (no) no.courseids = [...courseids];
    }

    function focar(chave: string): void {
        selecao = { tipo: 'no', chave };
        canvas?.focar(chave);
    }

    /** Cria um nó em rascunho no centro da área visível. */
    function criar(entidade: EntidadeCurriculoMapa): void {
        const centro = canvas?.centroMundo() ?? { x: 40, y: 40 };
        const chave = `rascunho:${++sequenciaRascunho}`;
        const novo: NoCurriculoMapa = {
            chave, entidade, id: 0, nome: '', codigo: '', descricao: '', x: centro.x, y: centro.y,
        };
        if (entidade === 'vinculo') {
            novo.unidadecurricularid = 0;
            novo.cargahoraria = '';
            // O vínculo exige um campo curricular: nascе com o primeiro cadastrado.
            novo.campoid = campos[0]?.id ?? 0;
            novo.courseids = [];
        }
        if (entidade === 'curriculo') novo.datainicio = '';
        if (entidade === 'avaliacao') {
            novo.quizids = [];
            novo.unidadesorfaos = [];
        }
        nos = [...nos, novo];
        selecao = { tipo: 'no', chave };
        aviso = `${ROTULO_ENTIDADE[entidade]} em rascunho: preencha a identificação e crie os vínculos antes de salvar.`;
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
            NIVEIS,
        );
        nos = nos.map((no) => {
            const posicao = posicoes.get(no.chave);
            return posicao ? { ...no, x: posicao.x, y: posicao.y } : no;
        });
        // Organizar não anuncia mais "Layout hierárquico aplicado." na barra de status.
        aviso = '';
        void tick().then(() => canvas?.centralizar());
    }

    function validar(): string {
        for (const no of pendentes) {
            if (no.entidade === 'vinculo') {
                if (!no.unidadecurricularid) {
                    return 'Selecione a unidade didática de cada vínculo.';
                }
                if (!no.campoid) {
                    return `Selecione o campo curricular da unidade “${no.nome || 'sem nome'}”.`;
                }
                if (!/^\d+$/.test(no.cargahoraria ?? '')) {
                    return `Informe a carga horária da unidade “${no.nome || 'sem nome'}”, somente com números.`;
                }
                if (!entradaDe(no.chave, 'curriculo')) {
                    return `Ligue a unidade “${no.nome || 'sem nome'}” a um currículo.`;
                }
                if (!entradaDe(no.chave, 'modulo')) {
                    return `Ligue a unidade “${no.nome || 'sem nome'}” a um módulo.`;
                }
                if (!entradaDe(no.chave, 'periodo')) {
                    return `Ligue a unidade “${no.nome || 'sem nome'}” a um tipo de período.`;
                }
                continue;
            }
            if (no.entidade === 'curriculo' && !no.datainicio) {
                return `Selecione a data de início do currículo “${no.nome}”.`;
            }
            if (no.entidade === 'avaliacao') {
                if (saidas(no.chave, 'vinculo').length === 0) {
                    return `Ligue a avaliação “${no.nome}” a ao menos uma unidade didática.`;
                }
                if (saidas(no.chave, 'avaliacao_tipo').length === 0) {
                    return `Ligue a avaliação “${no.nome}” a ao menos uma modalidade de avaliação.`;
                }
            }
        }
        // A mesma unidade não pode entrar duas vezes no mesmo currículo.
        const vistas = new Set<string>();
        for (const no of nos) {
            if (no.entidade !== 'vinculo' || !no.unidadecurricularid) continue;
            const curriculo = entradaDe(no.chave, 'curriculo');
            const chaveUnica = `${curriculo}:${no.unidadecurricularid}`;
            if (vistas.has(chaveUnica)) {
                return `A unidade didática “${no.nome}” aparece duas vezes no mesmo currículo.`;
            }
            vistas.add(chaveUnica);
        }
        return '';
    }

    function pedirSalvar(): void {
        if (salvando || carregando) return;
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

    function pedirConfirmacaoExclusao(chave: string): void {
        const no = porChave(chave);
        if (!no) return;
        erro = '';
        if (no.id === 0) {
            descartarNo(chave);
            return;
        }
        confirmacao = { tipo: 'excluir', chave };
    }

    function descartarNo(chave: string): void {
        const no = porChave(chave);
        arestas = arestas.filter((aresta) => aresta.de !== chave && aresta.para !== chave);
        nos = nos.filter((item) => item.chave !== chave);
        if (selecao?.tipo === 'no' && selecao.chave === chave) selecao = null;
        if (selecao?.tipo === 'aresta' && (selecao.de === chave || selecao.para === chave)) selecao = null;
        if (no) aviso = `Rascunho de ${ROTULO_ENTIDADE[no.entidade].toLowerCase()} descartado.`;
    }

    function excluirSelecao(atual: SelecaoMapa): void {
        if (atual.tipo === 'no') {
            pedirConfirmacaoExclusao(atual.chave);
            return;
        }
        desligar({ de: atual.de, para: atual.para });
    }

    /** Linhas do vínculo de um currículo, no contrato de curriculo_vinculos_salvar. */
    function linhasDoCurriculo(curriculoChave: string): Record<string, unknown>[] {
        return nos
            .filter((no) => no.entidade === 'vinculo' && entradaDe(no.chave, 'curriculo') === curriculoChave)
            .map((no) => ({
                id: no.id,
                unidadecurricularid: no.unidadecurricularid ?? 0,
                cargahoraria: no.cargahoraria ?? '',
                campoid: no.campoid ?? 0,
                modulotipoid: Number(entradaDe(no.chave, 'modulo').split(':')[1] ?? 0),
                periodotipoid: Number(entradaDe(no.chave, 'periodo').split(':')[1] ?? 0),
                courseids: no.courseids ?? [],
            }));
    }

    async function excluirConfirmado(): Promise<void> {
        const atual = confirmacao;
        if (!atual || atual.tipo !== 'excluir') return;
        confirmacao = null;
        const no = porChave(atual.chave);
        if (!no) return;
        excluindo = true;
        erro = '';

        if (no.entidade === 'vinculo') {
            const curriculo = entradaDe(no.chave, 'curriculo');
            const irmaos = nos.filter((item) => item.entidade === 'vinculo'
                && item.chave !== no.chave && entradaDe(item.chave, 'curriculo') === curriculo);
            if (irmaos.some((item) => alterado(item))) {
                excluindo = false;
                erro = 'Salve a estrutura antes de excluir uma unidade do currículo: há mudanças '
                    + 'pendentes nos outros vínculos deste currículo.';
                return;
            }
            const restantes = linhasDoCurriculo(curriculo).filter((linha) => linha.id !== no.id);
            if (!curriculo || restantes.length === 0) {
                excluindo = false;
                erro = 'O currículo precisa de ao menos uma unidade didática. Exclua o currículo ou '
                    + 'mantenha outra unidade.';
                return;
            }
            const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_vinculos_salvar', {
                curriculoid: Number(curriculo.split(':')[1] ?? 0),
                vinculos: restantes,
            });
            excluindo = false;
            if (!r.ok) {
                erro = r.error;
                return;
            }
            selecao = null;
            await carregar();
            aoSalvo('Unidade didática removida do currículo pelo mapa.');
            aviso = 'Vínculo excluído e pré-requisitos limpos.';
            return;
        }

        const entidade = no.entidade === 'avaliacao' ? 'avaliacao'
            : no.entidade === 'avaliacao_tipo' ? 'avaliacao_tipo'
                : no.entidade === 'curriculo' ? 'curriculo' : no.entidade;
        const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_excluir', {
            entidade, id: no.id,
        });
        excluindo = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        selecao = null;
        await carregar();
        aoSalvo(`${ROTULO_ENTIDADE[no.entidade]} excluído pelo mapa.`);
        aviso = 'Registro excluído e vínculos limpos.';
    }

    /** Grava as entidades simples (currículo, módulo, período e modalidade de avaliação). */
    async function salvarSimples(ids: Map<string, number>, novasChaves: Map<string, string>): Promise<number> {
        let gravados = 0;
        for (const entidade of ['modulo', 'periodo', 'curriculo', 'avaliacao_tipo'] as EntidadeCurriculoMapa[]) {
            const fila = nos.filter((no) => no.entidade === entidade && alterado(no));
            for (const no of fila) {
                const dados: Record<string, unknown> = {
                    name: no.nome.trim(),
                    title: no.codigo.trim(),
                    description: no.descricao.trim(),
                    entidade,
                };
                if (no.id > 0) dados.id = no.id;
                if (entidade === 'curriculo') dados.datainicio = no.datainicio;
                const resposta = await operationApi<{ id: number }>(
                    config.apiUrl, config.sesskey, 'curriculo_salvar', dados,
                );
                if (!resposta.ok) {
                    throw new Error(`Não foi possível salvar ${ROTULO_ENTIDADE[entidade].toLowerCase()} `
                        + `“${no.nome || 'sem nome'}”: ${resposta.error}`);
                }
                ids.set(no.chave, resposta.id);
                no.id = resposta.id;
                novasChaves.set(no.chave, `${entidade}:${resposta.id}`);
                gravados++;
            }
        }
        return gravados;
    }

    /** Grava os vínculos de cada currículo alterado, no contrato da etapa Vínculos. */
    async function salvarVinculos(ids: Map<string, number>): Promise<number> {
        let gravados = 0;
        for (const curriculo of nos.filter((no) => no.entidade === 'curriculo')) {
            const filhos = nos.filter((no) => no.entidade === 'vinculo'
                && entradaDe(no.chave, 'curriculo') === curriculo.chave);
            if (!filhos.some((no) => alterado(no))) continue;
            const curriculoid = ids.get(curriculo.chave) ?? curriculo.id;
            const resposta = await operationApi<{ vinculos: number }>(
                config.apiUrl, config.sesskey, 'curriculo_vinculos_salvar', {
                    curriculoid,
                    vinculos: filhos.map((no) => ({
                        id: no.id,
                        unidadecurricularid: no.unidadecurricularid ?? 0,
                        cargahoraria: no.cargahoraria ?? '',
                        campoid: no.campoid ?? 0,
                        modulotipoid: ids.get(entradaDe(no.chave, 'modulo')) ?? 0,
                        periodotipoid: ids.get(entradaDe(no.chave, 'periodo')) ?? 0,
                        courseids: no.courseids ?? [],
                    })),
                },
            );
            if (!resposta.ok) {
                throw new Error(`Não foi possível salvar os vínculos de “${curriculo.nome}”: ${resposta.error}`);
            }
            gravados += filhos.length;
        }
        return gravados;
    }

    /** Grava as avaliações alteradas com as unidades dos vínculos e os tipos escolhidos. */
    async function salvarAvaliacoes(ids: Map<string, number>, novasChaves: Map<string, string>): Promise<number> {
        let gravados = 0;
        for (const no of nos.filter((item) => item.entidade === 'avaliacao' && alterado(item))) {
            const unidadesAvaliadas = saidas(no.chave, 'vinculo').map(unidadeDe).filter((id) => id > 0);
            const tipos = saidas(no.chave, 'avaliacao_tipo')
                .map((chave) => ids.get(chave) ?? 0)
                .filter((id) => id > 0);
            const dados: Record<string, unknown> = {
                name: no.nome.trim(),
                description: no.descricao.trim(),
                entidade: 'avaliacao',
                unidadecurricularids: [...new Set([...unidadesAvaliadas, ...(no.unidadesorfaos ?? [])])],
                avaliacaotipoids: tipos,
                quizids: no.quizids ?? [],
            };
            if (no.id > 0) dados.id = no.id;
            const resposta = await operationApi<{ id: number }>(
                config.apiUrl, config.sesskey, 'curriculo_salvar', dados,
            );
            if (!resposta.ok) {
                throw new Error(`Não foi possível salvar a avaliação “${no.nome || 'sem nome'}”: ${resposta.error}`);
            }
            ids.set(no.chave, resposta.id);
            no.id = resposta.id;
            novasChaves.set(no.chave, `avaliacao:${resposta.id}`);
            gravados++;
        }
        return gravados;
    }

    /** Grava os pré-requisitos alterados depois de os vínculos terem id. */
    async function salvarPrerequisitos(plano: { curriculoid: number; unidadeid: number; ids: number[] }[]): Promise<void> {
        if (plano.length === 0) return;
        const lista = await operationApi<{ vinculos: VinculoCurriculo[] }>(
            config.apiUrl, config.sesskey, 'curriculo_listar',
        );
        if (!lista.ok) throw new Error(lista.error);
        for (const item of plano) {
            const vinculo = lista.vinculos.find((registro) => registro.curriculoid === item.curriculoid
                && registro.unidadecurricularid === item.unidadeid);
            if (!vinculo) continue;
            const resposta = await operationApi(
                config.apiUrl, config.sesskey, 'curriculo_prerequisitos_salvar', {
                    vinculoid: vinculo.id,
                    prerequisitoids: item.ids,
                },
            );
            if (!resposta.ok) throw new Error(resposta.error);
        }
    }

    /** Grava o mapa inteiro na ordem do currículo, com os mesmos serviços do formulário. */
    async function salvarEstrutura(): Promise<void> {
        confirmacao = null;
        salvando = true;
        erro = '';
        aviso = '';

        const ids = new Map<string, number>();
        for (const no of nos) {
            if (no.id > 0) ids.set(no.chave, no.id);
        }
        const novasChaves = new Map<string, string>();

        // Pré-requisitos desejados, capturados antes de recarregar os ids. O
        // currículo ainda pode ser rascunho, então guardamos a chave e o id sai
        // depois das entidades simples.
        const plano: { curriculoChave: string; unidadeid: number; ids: number[] }[] = [];
        for (const no of nos.filter((item) => item.entidade === 'vinculo' && alterado(item))) {
            plano.push({
                curriculoChave: entradaDe(no.chave, 'curriculo'),
                unidadeid: no.unidadecurricularid ?? 0,
                ids: entradas(no.chave, 'vinculo').map(unidadeDe).filter((id) => id > 0).sort(),
            });
        }

        try {
            let gravados = await salvarSimples(ids, novasChaves);
            gravados += await salvarVinculos(ids);
            gravados += await salvarAvaliacoes(ids, novasChaves);
            const planoComId = plano
                .map((item) => ({
                    curriculoid: ids.get(item.curriculoChave)
                        ?? Number(item.curriculoChave.split(':')[1] ?? 0),
                    unidadeid: item.unidadeid,
                    ids: item.ids,
                }))
                .filter((item) => {
                    if (item.curriculoid <= 0 || item.unidadeid <= 0) return false;
                    const gravado = prerequisitosIniciais.get(`${item.curriculoid}:${item.unidadeid}`);
                    // Vínculo novo sem pré-requisito não precisa de gravação extra.
                    return JSON.stringify(item.ids) !== gravado
                        && (item.ids.length > 0 || gravado !== undefined);
                });
            await salvarPrerequisitos(planoComId);
            // A seleção de um rascunho vira a chave definitiva depois do recarregar.
            const selecionadoAntes = selecao?.tipo === 'no' ? selecao.chave : null;
            salvando = false;
            await carregar();

            if (selecionadoAntes) {
                const nova = novasChaves.get(selecionadoAntes);
                selecao = nova && porChave(nova)
                    ? { tipo: 'no', chave: nova }
                    : porChave(selecionadoAntes) ? { tipo: 'no', chave: selecionadoAntes } : null;
            }

            aoSalvo(gravados === 1
                ? 'Design: 1 item do mapa do currículo gravado.'
                : `Design: ${gravados} itens do mapa do currículo gravados.`);
            aviso = 'Estrutura gravada. Os títulos novos já aparecem no mapa.';
        } catch (falha) {
            salvando = false;
            // A gravação é sequencial: recarrega o que já foi persistido para a
            // nova tentativa não reenviar vínculo já criado sem id.
            await carregar();
            erro = falha instanceof Error ? falha.message : 'Falha ao gravar o mapa do currículo.';
        }
    }

    function irParaVista(nova: 'modelo' | 'mapa' | 'lista' | 'matriz'): void {
        if (nova === vista) return;
        vista = nova;
        // A matriz é uma tabela (somente leitura): só o mapa precisa de layout.
        if (nova === 'mapa') {
            organizar();
        }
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
    function descricaoVinculos(no: NoCurriculoMapa): string {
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
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                disabled={vista !== 'mapa'} onclick={organizar}>
                Organizar
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                aria-pressed={vista === 'modelo'} onclick={() => irParaVista('modelo')}>
                Modelo
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                aria-pressed={vista === 'mapa'} onclick={() => irParaVista('mapa')}>
                Mapa
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                aria-pressed={vista === 'matriz'} onclick={() => irParaVista('matriz')}>
                Matriz
            </button>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                aria-pressed={vista === 'lista'} onclick={() => irParaVista('lista')}>
                Lista
            </button>
        </div>
        <p class="sys-muted gs-mapa-status" role="status">{status}</p>
    </div>

    {#if vista === 'mapa'}
        <p class="sys-muted gs-mapa-dica" id="gs-mapa-curriculo-dica">
            Arraste o fundo para navegar e use a roda do mouse para o zoom; os controles no canto
            inferior esquerdo aproximam, ajustam à tela e travam a edição do mapa. A alça à direita do
            nó cria vínculos. Teclado: Tab percorre os nós, Enter abre as propriedades, Delete remove o
            item selecionado e Esc limpa a seleção.
        </p>
        <div class="gs-mapa-filtro">
            <MultiSelect rotulo="Currículos no canvas" opcoes={opcoesCurriculos}
                bind:selecionados={curriculosCanvas}
                textoVazio="Nenhum currículo cadastrado." />
            <p class="sys-muted">
                Selecione um ou mais currículos para exibir só a estrutura deles no canvas. Sem
                seleção, todos os currículos aparecem.
            </p>
        </div>
    {/if}

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    <p class="sys-muted gs-mapa-aviso" role="status">{aviso}</p>

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando o mapa do currículo…</p>
    {:else if vista === 'modelo'}
        <!-- Documento modelo: identificação, organização por período/campo e a
             estrutura de unidades, avaliações, ementas e conteúdos. -->
        <ModeloCurriculo {config} />
    {:else if vista === 'matriz'}
        <!-- Matriz acadêmica: campo curricular × período, módulo pela cor da unidade. -->
        <MatrizCurricular {config} {nos} {arestas} {campos} />
    {:else}
        <div class="gs-mapa-grade">
            <PaletaMapa {nos} ordem={ORDEM_ENTIDADES} rotulos={ROTULO_ENTIDADE} criaveis={CRIAVEIS}
                dica="Arraste um item para o canvas para posicioná-lo — ou solte sobre outro nó para criar o vínculo. Unidade didática é a mesma do fluxo Unidade didática."
                aoFocar={focar} aoCriar={(entidade) => criar(entidade as EntidadeCurriculoMapa)} />

            {#if vista === 'mapa'}
                <CanvasGrafo bind:this={canvas} nos={nosVisiveis} arestas={arestasVisiveis} {selecao} {recusados}
                    tiposNo={TIPOS_NO} validarConexao={(de, para) => {
                        const origem = porChave(de);
                        const destino = porChave(para);
                        if (!origem || !destino || de === para) return null;
                        const par = arestaCanonica(origem.entidade, destino.entidade);
                        if (!par) return null;
                        const deCanonica = origem.entidade === par.de ? de : para;
                        const paraCanonica = origem.entidade === par.de ? para : de;
                        if (arestas.some((aresta) => aresta.de === deCanonica && aresta.para === paraCanonica)) {
                            return null;
                        }
                        return { de: deCanonica, para: paraCanonica };
                    }}
                    rotulo="Mapa do currículo"
                    descricaoId="gs-mapa-curriculo-dica"
                    vazio="O mapa está vazio. Crie um currículo na paleta para começar."
                    aoSelecionar={(nova) => (selecao = nova)} aoMoverNo={moverNo}
                    aoLigar={ligar} aoSoltarItem={soltarItem} />
            {:else}
                <div class="gs-mapa-lista" role="group" aria-label="Lista do currículo">
                    {#each ORDEM_ENTIDADES as entidade (entidade)}
                        {@const itens = nos.filter((no) => no.entidade === entidade)}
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
                                                {#if no.entidade === 'vinculo' && no.cargahoraria}
                                                    <span class="sys-muted">{no.cargahoraria}h</span>
                                                {/if}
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
                    {#if nos.length === 0}
                        <p class="sys-vazio">
                            O mapa está vazio. Crie um currículo na paleta para começar.
                        </p>
                    {/if}
                </div>
            {/if}

            <PropriedadesCurriculo no={noSelecionado} {nos} {arestas} {unidades} {cursos} {campos}
                aoCampo={alterarCampo} aoUnidade={trocarUnidade} aoCursos={trocarCursos}
                aoCampoCurricular={trocarCampoCurricular}
                aoLigar={ligar} aoDesligar={desligar} aoExcluir={pedirConfirmacaoExclusao}
                aoFocar={focar} aoFechar={() => (selecao = null)} />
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
    .gs-mapa-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.4rem;
    }
    .gs-mapa-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    .gs-mapa-status,
    .gs-mapa-dica {
        margin: 0;
        font-size: 0.72rem;
    }
    .gs-mapa-filtro {
        display: grid;
        gap: 0.3rem;
        margin-bottom: 0.45rem;
    }
    .gs-mapa-filtro p {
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
