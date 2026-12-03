<script lang="ts">
    /**
     * Visualização do Cronograma de aprendizagem — **Calendário de aprendizagem**
     * (desenho de `PainelPlano.png`).
     *
     * - **Cabeçalho**: "curso acadêmico | unidade didática" como título (sem ícone), com o seletor do discente
     *   (quem edita) à direita.
     * - **Progresso da <modalidade da unidade didática>** (ex.: Progresso da Disciplina): anel com os conteúdos concluídos, em andamento e
     *   pendentes — com discente, pela situação dele; sem discente, pelos eventos do
     *   conteúdo que já aconteceram (todos = concluído, alguns = em andamento).
     * - **Filtros** do calendário: eventos da unidade (os do plano), avaliações,
     *   e outras atividades (eventos da unidade fora do plano).
     * - **Calendário** do mês com as vistas Mês, Semana e Lista; cada dia marca
     *   evento (ponto azul), avaliação (frasco) e dia concluído (todos os diários do
     *   dia registrados). Os prazos do diário saíram da visualização.
     * - **Eventos do dia** escolhido em linha do tempo: horário, tópico, metodologias
     *   e conteúdos; o card abre o status do diário, os botões **Nova lista de
     *   presença** e **Novo diário de aprendizagem** (quem tem o serviço nas
     *   Autorizações; o pai abre o formulário com o evento já escolhido) e o cronograma de
     *   aprendizagem do discente no evento (com a edição das observações e fatos, snippet do pai).
     * - **Abas**: 1) Calendário (progresso, filtros, calendário, instruções do dia e
     *   legenda), 2) Avaliações no mês, 3) Customização do cronograma (divergências do
     *   diário do discente), 4) Conteúdos da <modalidade da unidade> e 5) Competências do perfil do curso.
     *   "Mostrar no calendário" nas abas 2 e 3 volta à aba 1 já no dia.
     *
     * As datas da programação são do fuso do site: o calendário trabalha com a data
     * de calendário (`aaaa-mm-dd`), nunca com o timestamp no fuso do navegador.
     */
    import { tick, type Snippet } from 'svelte';
    import {
        BadgeCheckOutline, BookOutline, CalendarEditOutline, CalendarMonthOutline, CheckCircleOutline, ChevronLeftOutline, ChevronRightOutline,
        ClipboardCheckOutline, ClipboardListOutline, ClockOutline, EditOutline, ExclamationCircleOutline, FileLinesOutline, FilterOutline,
        FlaskOutline, LayersOutline, PenOutline, ShareNodesOutline, UsersGroupOutline,
    } from 'flowbite-svelte-icons';
    import Selo from '../../lib/ui/Selo.svelte';
    import type { ConfigApp } from '../../lib/mount';
    import ExploradorFormacao from '../../relatorios/ExploradorFormacao.svelte';
    import { DIAS_SEMANA, isoDoDia, semanaDoDia, somarDias } from '../../lib/calendario';
    import { SEM_DATA, dataCurta, dataDoCalendario, isoNoFusoSite, mesAno } from '../../lib/datas';
    import {
        comSigla, daModalidade, rotuloSituacao,
        type CursoPlano, type EventoProgramacao, type EventoTopico, type Plano,
    } from './tipos';

    let {
        plano, curso, podeEditar, seletorDiscente, formObservacao, edicaoEventoid = 0, aoEditarObservacao,
        servicos = { listapresenca: false, diario: false, rotina: false }, aoNovoServico, exploradorUrl = '', configApi = null,
    }: {
        plano: Plano;
        curso: CursoPlano | null;
        podeEditar: boolean;
        /** Seletor do discente (quem edita), no canto do cabeçalho. */
        seletorDiscente?: Snippet;
        /** Formulário das observações e fatos do discente no evento (do pai). */
        formObservacao?: Snippet<[{ eventoid: number }]>;
        /** Evento com o formulário aberto (0 = nenhum). */
        edicaoEventoid?: number;
        aoEditarObservacao?: (eventoid: number, atual: EventoTopico['discente']) => void;
        /** Serviços que o usuário pode abrir num evento (Autorizações). */
        servicos?: { listapresenca: boolean; diario: boolean; rotina?: boolean };
        /**
         * Abre a nova lista de presença ou o novo diário de aprendizagem do evento, ou o
         * novo diário de rotina do dia (o evento dá o curso da agenda e o dia).
         */
        aoNovoServico?: (fluxo: 'listapresenca' | 'diario' | 'rotina', eventoid: number) => void;
        /**
         * Página da Gestão (`gestao.php`) para abrir o Explorador de competências;
         * vazia quando o usuário não lê o Explorador (o botão some).
         */
        exploradorUrl?: string;
        /** Configuração da API para o Explorador embutido no modal. */
        configApi?: ConfigApp | null;
    } = $props();

    const hoje = isoNoFusoSite(Math.floor(Date.now() / 1000));

    /** Abas da visualização (tablist com setas, Home e End, §17). */
    type AbaPlano = 'calendario' | 'avaliacoes' | 'customizacao' | 'conteudos' | 'competencias';
    const ABAS: { valor: AbaPlano; rotulo: string }[] = [
        { valor: 'calendario', rotulo: 'Calendário' },
        { valor: 'avaliacoes', rotulo: 'Avaliações no mês' },
        { valor: 'customizacao', rotulo: 'Customização' },
        { valor: 'conteudos', rotulo: 'Conteúdos da unidade' },
        { valor: 'competencias', rotulo: 'Competências do perfil' },
    ];
    let aba = $state<AbaPlano>('calendario');
    let botoesAba: HTMLButtonElement[] = $state([]);

    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = ABAS.length;
        let proximo = -1;
        if (evento.key === 'ArrowRight') proximo = (indice + 1) % total;
        else if (evento.key === 'ArrowLeft') proximo = (indice - 1 + total) % total;
        else if (evento.key === 'Home') proximo = 0;
        else if (evento.key === 'End') proximo = total - 1;
        if (proximo < 0) return;
        evento.preventDefault();
        aba = ABAS[proximo].valor;
        await tick();
        botoesAba[proximo]?.focus();
    }
    let comDiscente = $derived(plano.discenteid > 0);
    /** Perfis por competências do curso, com a conclusão de cada competência. */
    let perfis = $derived(plano.perfis ?? []);
    let eventoPorId = $derived(new Map(plano.eventos.map((e) => [e.id, e])));
    let metodologiaPorId = $derived(new Map(plano.metodologias.map((m) => [m.id, m])));
    let conteudoPorId = $derived(new Map(plano.ementas.flatMap((e) => e.conteudos.map((c) => [c.id, c]))));
    let tiposAvaliacao = $derived(new Map(plano.avaliacoes.tipos.map((t) => [t.id, t.title])));
    let avaliacaoPorId = $derived(new Map(
        plano.avaliacoes.vinculos
            .flatMap((v) => v.avaliacoes)
            .map((a) => [a.id, {
                id: a.id,
                titulo: a.sigla ? `${a.sigla} (${a.title})` : a.title,
                modalidade: tiposAvaliacao.get(a.avaliacaotipoid) ?? '',
            }]),
    ));

    /** Data do calendário (aaaa-mm-dd) do evento, no fuso do site. */
    function isoDoEvento(evento: EventoProgramacao | undefined): string {
        return evento ? evento.datacalendario || isoNoFusoSite(evento.data) : '';
    }

    function dataIso(iso: string): string {
        return dataDoCalendario(iso, null);
    }

    // ---- Eventos do plano (um por evento, com os tópicos que o citam). ----

    interface ItemEvento {
        eventoid: number;
        evento: EventoProgramacao | undefined;
        iso: string;
        topicos: string[];
        ev: EventoTopico;
        avaliacaoids: number[];
        noPlano: boolean;
        /** Reprogramado para esta unidade pela lista de presença (fora dos tópicos dela). */
        reprogramado?: boolean;
    }

    let topicos = $derived(plano.topicos.filter((t) => t.eventos.length > 0));

    let eventosDoPlano = $derived.by(() => {
        const mapa = new Map<number, ItemEvento>();
        topicos.forEach((topico, indice) => {
            const rotulo = `Tópico ${String(indice + 1).padStart(2, '0')} • ${topico.curso}`;
            for (const ev of topico.eventos) {
                const avId = Number(ev.avaliacaoid ?? 0);
                const atual = mapa.get(ev.eventoid);
                if (atual) {
                    if (!atual.topicos.includes(rotulo)) atual.topicos.push(rotulo);
                    if (avId > 0 && !atual.avaliacaoids.includes(avId)) {
                        atual.avaliacaoids = [...atual.avaliacaoids, avId];
                    }
                    // Metodologias e conteúdos de todos os tópicos do evento.
                    atual.ev = {
                        ...atual.ev,
                        metodologiaids: [...new Set([...atual.ev.metodologiaids, ...ev.metodologiaids])],
                        conteudoids: [...new Set([...atual.ev.conteudoids, ...ev.conteudoids])],
                        avaliacaoid: atual.ev.avaliacaoid || avId,
                    };
                    continue;
                }
                const evento = eventoPorId.get(ev.eventoid);
                mapa.set(ev.eventoid, {
                    eventoid: ev.eventoid,
                    evento,
                    iso: isoDoEvento(evento),
                    topicos: [rotulo],
                    ev,
                    avaliacaoids: avId > 0 ? [avId] : [],
                    noPlano: true,
                });
            }
        });
        // Eventos reprogramados para esta unidade (lista de presença): entram no plano
        // dela, com o diário do discente; o cronograma de aprendizagem da turma deles é o da unidade original.
        for (const ev of plano.reprogramados ?? []) {
            if (mapa.has(ev.eventoid)) continue;
            const evento = eventoPorId.get(ev.eventoid);
            const de = evento?.reprogramadode?.join(', ') ?? '';
            const avId = Number(ev.avaliacaoid ?? 0);
            mapa.set(ev.eventoid, {
                eventoid: ev.eventoid, evento, iso: isoDoEvento(evento), ev,
                avaliacaoids: avId > 0 ? [avId] : [],
                noPlano: true, reprogramado: true,
                topicos: [de ? `Reprogramado de ${de}` : 'Reprogramado para esta unidade'],
            });
        }
        return mapa;
    });

    /** Eventos da unidade que o plano ainda não cita ("Outras atividades"). */
    let outrosEventos = $derived(plano.eventos
        .filter((e) => !eventosDoPlano.has(e.id))
        .map((e): ItemEvento => ({
            eventoid: e.id, evento: e, iso: isoDoEvento(e), topicos: [], avaliacaoids: [], noPlano: false,
            ev: { eventoid: e.id, metodologiaids: [], ementaids: [], conteudoids: [] },
        })));

    type Status = { rotulo: string; tom: 'sucesso' | 'aviso' | 'neutro' };
    /** Status da lista de presença do evento. */
    function statusLista(item: ItemEvento): Status {
        const n = item.evento?.listaspresenca ?? 0;
        if (n > 0) return { rotulo: n === 1 ? 'Registrada' : `${n} registradas`, tom: 'sucesso' };
        return item.iso > hoje ? { rotulo: 'Agendada', tom: 'neutro' } : { rotulo: 'Pendente', tom: 'aviso' };
    }

    /** Status do diário de aprendizagem do evento. */
    function statusDiario(item: ItemEvento): Status {
        const futuro = item.iso > hoje;
        if (comDiscente) {
            if (item.ev.discente) return { rotulo: 'Registrado', tom: 'sucesso' };
            return futuro ? { rotulo: 'Agendado', tom: 'neutro' } : { rotulo: 'Pendente', tom: 'aviso' };
        }
        const n = item.ev.registros ?? 0;
        if (n > 0) return { rotulo: `${n} registrado(s)`, tom: 'sucesso' };
        return futuro ? { rotulo: 'Agendado', tom: 'neutro' } : { rotulo: 'Pendente', tom: 'aviso' };
    }

    // ---- Avaliações com data (eventos da programação que contêm a avaliação). ----

    interface ItemAvaliacao {
        id: number;
        eventoid: number;
        titulo: string;
        modalidade: string;
        iso: string;
        starttime: string;
        endtime: string;
        agenda: string;
        eventoNome: string;
    }

    let avaliacoes = $derived(plano.avaliacoes.vinculos.flatMap((v) => v.avaliacoes).flatMap((a): ItemAvaliacao[] => {
        const eventos = plano.avaliacaoeventos?.[a.id] ?? [];
        const titulo = a.sigla || a.title;
        const modalidade = tiposAvaliacao.get(a.avaliacaotipoid) ?? '';
        return eventos.map((ev) => ({
            id: a.id,
            eventoid: ev.eventoid,
            titulo,
            modalidade,
            iso: ev.datacalendario || isoNoFusoSite(ev.data),
            starttime: ev.starttime,
            endtime: ev.endtime,
            agenda: ev.agenda,
            eventoNome: ev.nome,
        }));
    }));

    // ---- Filtros e dias. ----

    let filtros = $state({ eventos: true, avaliacoes: true, outros: false });

    interface Dia {
        eventos: ItemEvento[];
        avaliacoes: ItemAvaliacao[];
        concluido: boolean;
    }

    function ordenarEventos(lista: ItemEvento[]): ItemEvento[] {
        return [...lista].sort((a, b) => (a.evento?.starttime ?? '').localeCompare(b.evento?.starttime ?? ''));
    }

    let dias = $derived.by(() => {
        const mapa = new Map<string, Dia>();
        const dia = (iso: string): Dia => {
            let d = mapa.get(iso);
            if (!d) { d = { eventos: [], avaliacoes: [], concluido: false }; mapa.set(iso, d); }
            return d;
        };
        for (const item of eventosDoPlano.values()) if (item.iso) dia(item.iso).eventos.push(item);
        for (const item of outrosEventos) if (item.iso) dia(item.iso).eventos.push(item);
        for (const a of avaliacoes) if (a.iso) dia(a.iso).avaliacoes.push(a);
        for (const d of mapa.values()) {
            d.eventos = ordenarEventos(d.eventos);
            d.avaliacoes.sort((a, b) => a.starttime.localeCompare(b.starttime) || a.titulo.localeCompare(b.titulo));
            const doPlano = d.eventos.filter((e) => e.noPlano);
            const status = doPlano.map(statusDiario);
            d.concluido = doPlano.length > 0 && status.every((s) => s.tom === 'sucesso');
        }
        return mapa;
    });

    /** O que o dia mostra depois dos filtros. */
    function visivel(iso: string): Dia {
        const d = dias.get(iso);
        if (!d) return { eventos: [], avaliacoes: [], concluido: false };
        return {
            eventos: d.eventos.filter((e) => (e.noPlano ? filtros.eventos : filtros.outros)),
            avaliacoes: filtros.avaliacoes ? d.avaliacoes : [],
            concluido: filtros.eventos && d.concluido,
        };
    }

    // ---- Mês, dia escolhido e vista. ----

    /** Primeiro dia com evento do plano a partir de hoje (senão o último). */
    function diaInicial(): string {
        const comEvento = [...eventosDoPlano.values()].map((e) => e.iso).filter(Boolean).sort();
        return comEvento.find((iso) => iso >= hoje) ?? comEvento[comEvento.length - 1] ?? hoje;
    }

    let diaEscolhido = $state(diaInicial());
    let mes = $state(diaInicial().slice(0, 7));
    // Outra unidade (ou outro curso) volta ao próximo dia com evento do plano.
    let unidadeVista = 0;
    $effect(() => {
        const id = plano.unidade.id;
        if (unidadeVista === 0) {
            unidadeVista = id;
        } else if (id !== unidadeVista) {
            unidadeVista = id;
            diaEscolhido = diaInicial();
            mes = diaEscolhido.slice(0, 7);
        }
    });
    let vista = $state<'mes' | 'semana' | 'lista'>('mes');

    function dataLocal(iso: string): Date {
        const [a, m, d] = iso.split('-').map(Number);
        return new Date(a, (m || 1) - 1, d || 1);
    }

    let rotuloMes = $derived.by(() => {
        const texto = mesAno(dataLocal(`${mes}-01`)).replace(' de ', ' / ');
        return texto.charAt(0).toUpperCase() + texto.slice(1);
    });

    /** Células do mês (aaaa-mm-dd), de domingo a sábado, com `null` nos vazios. */
    let celulas = $derived.by(() => {
        const base = dataLocal(`${mes}-01`);
        const total = new Date(base.getFullYear(), base.getMonth() + 1, 0).getDate();
        const lista: (string | null)[] = Array(base.getDay()).fill(null);
        for (let d = 1; d <= total; d++) lista.push(isoDoDia(new Date(base.getFullYear(), base.getMonth(), d)));
        while (lista.length % 7) lista.push(null);
        return lista;
    });

    /** A semana (domingo a sábado) do dia escolhido. */
    let semana = $derived(semanaDoDia(somarDias(diaEscolhido, 1)).map((iso) => somarDias(iso, -1)));

    /** Dias do mês com algo visível, para a vista Lista. */
    let diasDoMes = $derived([...dias.keys()].filter((iso) => iso.startsWith(mes)).sort()
        .filter((iso) => { const v = visivel(iso); return v.eventos.length || v.avaliacoes.length; }));

    function trocarMes(passo: number): void {
        const base = dataLocal(`${mes}-01`);
        mes = isoDoDia(new Date(base.getFullYear(), base.getMonth() + passo, 1)).slice(0, 7);
    }

    function trocarSemana(passo: number): void {
        diaEscolhido = somarDias(diaEscolhido, passo * 7);
        mes = diaEscolhido.slice(0, 7);
    }

    function escolher(iso: string): void {
        diaEscolhido = iso;
        if (!iso.startsWith(mes)) mes = iso.slice(0, 7);
    }

    /** Das abas Avaliações e Customização: volta ao calendário já no dia. */
    function mostrarNoCalendario(iso: string): void {
        escolher(iso);
        aba = 'calendario';
    }

    function rotuloDia(iso: string): string {
        const v = visivel(iso);
        const partes = [dataIso(iso)];
        if (v.eventos.length) partes.push(`${v.eventos.length} instrução(ões)`);
        if (v.avaliacoes.length) partes.push(`${v.avaliacoes.length} avaliação(ões)`);
        if (v.concluido) partes.push('concluído');
        if (iso === hoje) partes.push('hoje');
        return partes.join(', ');
    }

    let doDia = $derived(visivel(diaEscolhido));
    // Instrução do dia ainda na programação: dá ao "Novo diário de rotina" a agenda
    // (o curso acadêmico) e o dia (0 = nenhuma; o botão não aparece).
    /** Instruções do dia agrupadas por agenda (na ordem em que aparecem), uma coluna por agenda. */
    let agendasDoDia = $derived.by(() => {
        const grupos = new Map<string, { id: string; agenda: string; itens: typeof doDia.eventos }>();
        for (const item of doDia.eventos) {
            const agenda = item.evento?.agenda || 'Sem agenda';
            let grupo = grupos.get(agenda);
            if (!grupo) {
                grupo = { id: `gs-cal-agenda-${grupos.size}`, agenda, itens: [] };
                grupos.set(agenda, grupo);
            }
            grupo.itens.push(item);
        }
        return [...grupos.values()];
    });
    let eventoDoDia = $derived(doDia.eventos.find((item) => item.evento)?.eventoid ?? 0);
    let avaliacoesDoMes = $derived(avaliacoes.filter((a) => a.iso.startsWith(mes)).sort((a, b) => a.iso.localeCompare(b.iso)));
    // ---- Divergência do discente com o cronograma de aprendizagem da turma. ----

    /*
     * O diário de aprendizagem grava, por discente e evento, as
     * metodologias, ementas e conteúdos dele; o cronograma de aprendizagem da turma é o do evento nos
     * tópicos (a união de `item.ev`). O que o discente tem a mais está **fora do
     * cronograma de aprendizagem da turma**; o que a turma prevê e ele não tem foi **retirado**. Só
     * leitura: a divergência é permitida e é sinalizada como no diário.
     */
    type Divergencia = { rotulo: string; fora: string[]; retirados: string[] };
    let ementaPorId = $derived(new Map(plano.ementas.map((e) => [e.id, e.titulo])));

    function divergencias(item: ItemEvento): Divergencia[] {
        const discente = item.ev.discente;
        // O evento reprogramado não tem cronograma de aprendizagem da turma nesta unidade: não há com o que comparar.
        if (!item.noPlano || item.reprogramado || !discente) return [];
        const comparar = (rotulo: string, daTurma: number[], doDiscente: { id: number; title: string; sigla?: string }[],
            nome: (id: number) => string): Divergencia => {
            const turma = new Set(daTurma);
            const dele = new Set(doDiscente.map((i) => i.id));
            const rotuloDele = new Map(doDiscente.map((i) => [i.id, i.sigla ? `${i.sigla} — ${i.title}` : i.title]));
            return {
                rotulo,
                fora: [...dele].filter((id) => !turma.has(id)).map((id) => rotuloDele.get(id) ?? nome(id)),
                retirados: [...turma].filter((id) => !dele.has(id)).map(nome),
            };
        };
        return [
            comparar('Metodologias', item.ev.metodologiaids, discente.metodologias, (id) => {
                const m = metodologiaPorId.get(id);
                return m ? (m.sigla ? `${m.sigla} — ${m.titulo}` : m.titulo) : `#${id}`;
            }),
            comparar('Ementas', item.ev.ementaids, discente.ementas, (id) => ementaPorId.get(id) ?? `#${id}`),
            comparar('Conteúdos curriculares', item.ev.conteudoids, discente.conteudos,
                (id) => conteudoPorId.get(id)?.titulo ?? `#${id}`),
        ].filter((d) => d.fora.length > 0 || d.retirados.length > 0);
    }

    function totalDivergencias(item: ItemEvento): number {
        return divergencias(item).reduce((n, d) => n + d.fora.length + d.retirados.length, 0);
    }

    /** Eventos do plano em que o diário do discente diverge do cronograma de aprendizagem da turma (todos os meses). */
    let eventosDivergentes = $derived(comDiscente
        ? [...eventosDoPlano.values()].filter((e) => totalDivergencias(e) > 0)
            .sort((a, b) => `${a.iso} ${a.evento?.starttime ?? ''}`.localeCompare(`${b.iso} ${b.evento?.starttime ?? ''}`))
        : []);

    // ---- Progresso da unidade. ----

    /**
     * "da <modalidade da unidade didática>" (Disciplina, Atividade complementar...), com
     * "do" nas modalidades masculinas (Estágio supervisionado, Projeto didático). Sem
     * modalidade: "da unidade didática". Usado nos títulos "Progresso …" e "Conteúdos …".
     */
    let tituloProgresso = $derived(`Progresso ${daModalidade(plano.unidade.modalidade)}`);
    let tituloConteudos = $derived(`Conteúdos ${daModalidade(plano.unidade.modalidade)}`);

    /**
     * Explorador de competências já filtrado: o curso acadêmico, os currículos do curso
     * que trazem a unidade, a unidade e as competências ligadas a algum conteúdo
     * curricular da unidade (de qualquer ementa dela).
     */
    let filtrosExplorador = $derived({
        curso: [plano.curso.id],
        curriculo: plano.unidade.curriculoids ?? [],
        unidade: [plano.unidade.id],
        competencia: [...new Set(plano.ementas.flatMap((e) => e.conteudos.flatMap((c) => c.competencias.map((k) => k.id))))],
    });

    // Explorador de competências num modal (embutido), sem sair do Cronograma.
    let dialogoExplorador = $state<HTMLDialogElement>();
    let exploradorAberto = $state(false);
    let gatilhoExplorador: HTMLElement | null = null;

    function abrirExplorador(evento: MouseEvent): void {
        gatilhoExplorador = evento.currentTarget as HTMLElement;
        exploradorAberto = true;
        void tick().then(() => dialogoExplorador?.showModal());
    }

    function fecharExplorador(): void {
        dialogoExplorador?.close();
    }

    /** Esc ou Fechar: desmonta o explorador e devolve o foco ao botão (§17). */
    function aoFecharExplorador(): void {
        exploradorAberto = false;
        gatilhoExplorador?.focus();
    }

    /**
     * Progresso do conteúdo. Com discente vem do servidor (`progresso` do conteúdo),
     * pela mesma regra da situação gravada — subturma, reprogramação e divergência do
     * diário —, para a barra não divergir do anel. Sem discente, pelos eventos do
     * plano que já aconteceram.
     */
    /**
     * Árvore de conteúdos da ementa (desenho `Árvore de Conteúdos.png`): o conteúdo de
     * nível 1 na primeira linha e os seguintes, na ordem do currículo, em linhas de dois (o CSS desenha o nível 1 embaixo).
     */
    function linhasArvore<T>(itens: T[]): T[][] {
        if (itens.length === 0) return [];
        const linhas: T[][] = [[itens[0]]];
        for (let i = 1; i < itens.length; i += 2) linhas.push(itens.slice(i, i + 2));
        return linhas;
    }

    /**
     * Conector entre duas linhas da árvore, no viewBox 0–100 × 0–20: cada nó de cima
     * desce até o meio, uma barra liga todos e cada nó de baixo recebe a sua descida.
     * Os centros são os das colunas iguais da linha ((2i + 1) / 2n).
     */
    function conector(acima: number, abaixo: number): string {
        const centros = (n: number) => Array.from({ length: n }, (_, i) => ((2 * i + 1) * 100) / (2 * n));
        const a = centros(acima);
        const b = centros(abaixo);
        const todos = [...a, ...b];
        const partes = a.map((x) => `M${x} 0V10`);
        if (Math.min(...todos) !== Math.max(...todos)) partes.push(`M${Math.min(...todos)} 10H${Math.max(...todos)}`);
        partes.push(...b.map((x) => `M${x} 10V20`));
        return partes.join('');
    }

    function progresso(conteudoid: number): { feitos: number; total: number; pct: number } {
        let total = 0;
        let feitos = 0;
        const doServidor = comDiscente ? conteudoPorId.get(conteudoid)?.progresso : null;
        if (doServidor) {
            total = doServidor.total;
            feitos = doServidor.feitos;
        } else if (!comDiscente) {
            for (const item of eventosDoPlano.values()) {
                if (!item.ev.conteudoids.includes(conteudoid)) continue;
                total++;
                if (item.iso <= hoje) feitos++;
            }
        }
        return { feitos, total, pct: total ? Math.round((feitos / total) * 100) : 0 };
    }

    let resumo = $derived.by(() => {
        let concluidos = 0;
        let andamento = 0;
        let pendentes = 0;
        for (const conteudo of conteudoPorId.values()) {
            let situacao: string = conteudo.situacao;
            if (!comDiscente) {
                const p = progresso(conteudo.id);
                situacao = p.total && p.feitos === p.total ? 'concluido' : p.feitos ? 'em_andamento' : 'nao_concluido';
            }
            if (situacao === 'concluido') concluidos++;
            else if (situacao === 'em_andamento') andamento++;
            else pendentes++;
        }
        const total = concluidos + andamento + pendentes;
        return { concluidos, andamento, pendentes, pct: total ? Math.round((concluidos / total) * 100) : 0 };
    });

    function tomSituacao(valor: string): 'sucesso' | 'aviso' | 'erro' {
        return valor === 'concluido' ? 'sucesso' : valor === 'em_andamento' ? 'aviso' : 'erro';
    }
</script>

<!-- Cabeçalho: curso acadêmico | unidade didática. -->
<header class="gs-cal-cabecalho">
    <div class="gs-cal-cabecalho-texto">
        <h4>
            {curso ? comSigla(curso.titulo, curso.sigla) : SEM_DATA}
            <span class="gs-cal-sep" aria-hidden="true">|</span>
            {comSigla(plano.unidade.titulo, plano.unidade.sigla)}
        </h4>
        {#if comDiscente}
            <p>
                Situação da unidade:
                <Selo tom={tomSituacao(plano.unidade.situacao)} tamanho="sm">{rotuloSituacao(plano.unidade.situacao)}</Selo>
            </p>
        {/if}
    </div>
    {#if seletorDiscente}
        <div class="gs-cal-discente">{@render seletorDiscente()}</div>
    {/if}
</header>

<!-- Abas: calendário, avaliações, customização, conteúdos e competências. -->
<div class="gs-md-abas gs-cal-abas" role="tablist" aria-label="Cronograma de aprendizagem">
    {#each ABAS as item, indice (item.valor)}
        <button type="button" role="tab" id={`gs-cal-aba-${item.valor}`} aria-controls={`gs-cal-painel-${item.valor}`}
            aria-selected={aba === item.valor} tabindex={aba === item.valor ? 0 : -1} class="gs-md-aba"
            bind:this={botoesAba[indice]} onclick={() => (aba = item.valor)} onkeydown={(evento) => teclarAba(evento, indice)}>
            {#if item.valor === 'calendario'}<CalendarMonthOutline />
            {:else if item.valor === 'avaliacoes'}<FlaskOutline />
            {:else if item.valor === 'customizacao'}<ExclamationCircleOutline />
            {:else if item.valor === 'conteudos'}<LayersOutline />
            {:else}<BadgeCheckOutline />{/if}
            {item.valor === 'conteudos' ? tituloConteudos : item.rotulo}
            {#if item.valor === 'avaliacoes'}<span class="gs-cal-aba-total">{avaliacoesDoMes.length}</span>
            {:else if item.valor === 'customizacao' && comDiscente}<span class="gs-cal-aba-total">{eventosDivergentes.length}</span>{/if}
        </button>
    {/each}
</div>

{#if aba === 'calendario'}
<div class="gs-cal-painel" role="tabpanel" id="gs-cal-painel-calendario" aria-labelledby="gs-cal-aba-calendario" tabindex="0">
    <div class="gs-cal-topo">
        <div class="gs-cal-coluna">
            <!-- Progresso da <modalidade da unidade didática>. -->
            <section class="gs-cal-cartao" aria-labelledby="gs-cal-progresso">
                <h5 id="gs-cal-progresso" class="gs-cal-cartao-titulo">{tituloProgresso}</h5>
                <div class="gs-cal-progresso">
                    <div class="gs-cal-anel" style:--pct={`${resumo.pct}%`} role="progressbar"
                        aria-valuemin="0" aria-valuemax="100" aria-valuenow={resumo.pct}
                        aria-label="Conteúdos curriculares concluídos">
                        <span>{resumo.pct}%</span>
                    </div>
                    <ul class="gs-cal-resumo">
                        <li><span class="gs-cal-ok"><CheckCircleOutline /></span> Concluídos <strong>{resumo.concluidos}</strong></li>
                        <li><span class="gs-cal-info"><ClockOutline /></span> Em andamento <strong>{resumo.andamento}</strong></li>
                        <li><span class="gs-cal-prazo"><ExclamationCircleOutline /></span> Pendentes <strong>{resumo.pendentes}</strong></li>
                    </ul>
                </div>
                {#if comDiscente}
                    <p class="sys-muted gs-cal-nota">Conteúdos curriculares pela situação do discente.</p>
                {/if}
            </section>

            <!-- Filtros do calendário. -->
            <fieldset class="gs-cal-cartao gs-cal-filtros">
                <legend class="gs-cal-cartao-titulo"><FilterOutline /> Filtros</legend>
                <label><input type="checkbox" bind:checked={filtros.eventos} /> Instruções da unidade</label>
                <label><input type="checkbox" bind:checked={filtros.avaliacoes} /> Avaliações</label>
                <label><input type="checkbox" bind:checked={filtros.outros} /> Outras atividades</label>
            </fieldset>
        </div>

        <!-- Calendário: Mês, Semana e Lista. -->
        <section class="gs-cal-cartao gs-cal-calendario" aria-label="Calendário de aprendizagem">
            <div class="gs-cal-barra">
                <button type="button" class="gs-cal-seta" aria-label={vista === 'semana' ? 'Semana anterior' : 'Mês anterior'}
                    onclick={() => (vista === 'semana' ? trocarSemana(-1) : trocarMes(-1))}><ChevronLeftOutline /></button>
                <span class="gs-cal-mes" aria-live="polite">{rotuloMes}</span>
                <button type="button" class="gs-cal-seta" aria-label={vista === 'semana' ? 'Próxima semana' : 'Próximo mês'}
                    onclick={() => (vista === 'semana' ? trocarSemana(1) : trocarMes(1))}><ChevronRightOutline /></button>
                <div class="gs-cal-vistas" role="group" aria-label="Vista do calendário">
                    <button type="button" aria-pressed={vista === 'mes'} onclick={() => (vista = 'mes')}>Mês</button>
                    <button type="button" aria-pressed={vista === 'semana'} onclick={() => (vista = 'semana')}>Semana</button>
                    <button type="button" aria-pressed={vista === 'lista'} onclick={() => (vista = 'lista')}>Lista</button>
                </div>
            </div>

            {#if vista === 'lista'}
                {#if diasDoMes.length === 0}
                    <p class="sys-vazio">Nada no calendário deste mês com os filtros escolhidos.</p>
                {:else}
                    <ul class="gs-cal-lista">
                        {#each diasDoMes as iso (iso)}
                            {@const v = visivel(iso)}
                            <li>
                                <button type="button" class="gs-cal-lista-dia" aria-pressed={iso === diaEscolhido}
                                    onclick={() => escolher(iso)}>
                                    <strong>{dataIso(iso)}</strong>
                                    <span>
                                        {#each v.eventos as item (item.eventoid)}
                                            <span class="gs-cal-lista-item"><span class="gs-cal-ponto" class:gs-cal-ponto-fora={!item.noPlano}></span>
                                                {item.evento?.starttime}–{item.evento?.endtime} · {item.evento?.nome}</span>
                                        {/each}
                                        {#each v.avaliacoes as a (`${a.id}-${a.eventoid}`)}
                                            <span class="gs-cal-lista-item gs-cal-av"><FlaskOutline /> {a.titulo}{a.starttime ? ` · ${a.starttime}–${a.endtime}` : ''}</span>
                                        {/each}
                                    </span>
                                </button>
                            </li>
                        {/each}
                    </ul>
                {/if}
            {:else}
                <div class="gs-cal-grade" class:gs-cal-grade-semana={vista === 'semana'} role="grid" aria-label={`Calendário de ${rotuloMes}`}>
                    <div class="gs-cal-linha" role="row">
                        {#each DIAS_SEMANA as nome (nome)}
                            <span class="gs-cal-semana" role="columnheader">{nome}</span>
                        {/each}
                    </div>
                    {#each vista === 'semana' ? [semana] : Array.from({ length: celulas.length / 7 }, (_, i) => celulas.slice(i * 7, i * 7 + 7)) as linha, indice (indice)}
                        <div class="gs-cal-linha" role="row">
                            {#each linha as iso, coluna (coluna)}
                                <div class="gs-cal-celula" role="gridcell">
                                    {#if iso}
                                        {@const v = visivel(iso)}
                                        {@const temEvento = v.eventos.some((e) => e.noPlano)}
                                        <button type="button" class="gs-cal-dia"
                                            class:gs-cal-dia-evento={temEvento || v.eventos.length > 0}
                                            class:gs-cal-dia-avaliacao={v.avaliacoes.length > 0}
                                            class:gs-cal-dia-concluido={v.concluido}
                                            class:gs-cal-dia-hoje={iso === hoje}
                                            class:gs-cal-dia-outro-mes={!iso.startsWith(mes)}
                                            aria-pressed={iso === diaEscolhido} aria-label={rotuloDia(iso)}
                                            onclick={() => escolher(iso)}>
                                            <span class="gs-cal-numero">{Number(iso.slice(8))}</span>
                                            <span class="gs-cal-marcas" aria-hidden="true">
                                                {#if v.avaliacoes.length}
                                                    <FlaskOutline />
                                                {:else if v.concluido}
                                                    <CheckCircleOutline />
                                                {:else if v.eventos.length}
                                                    <span class="gs-cal-ponto" class:gs-cal-ponto-fora={!temEvento}></span>
                                                {/if}
                                            </span>
                                            {#if vista === 'semana'}
                                                {#each v.eventos as item (item.eventoid)}
                                                    <span class="gs-cal-semana-item">{item.evento?.starttime} {item.evento?.nome}</span>
                                                {/each}
                                                {#each v.avaliacoes as a (`${a.id}-${a.eventoid}`)}
                                                    <span class="gs-cal-semana-item gs-cal-av">{a.starttime} {a.titulo}</span>
                                                {/each}
                                            {/if}
                                        </button>
                                    {/if}
                                </div>
                            {/each}
                        </div>
                    {/each}
                </div>
            {/if}
        </section>
    </div>

    <!-- Instruções do dia escolhido. O botão do diário de rotina fica no corpo. -->
    <section class="gs-cal-cartao" aria-labelledby="gs-cal-dia-titulo">
        <h5 class="gs-cal-cartao-titulo gs-cal-titulo-grande">
            <CalendarMonthOutline /> <span id="gs-cal-dia-titulo">Tempos de instrução de {dataIso(diaEscolhido)}</span>
            <span class="gs-cal-acordeao-total sys-muted">{doDia.eventos.length} instrução(ões)</span>
        </h5>
        <div class="gs-cal-acordeao-corpo">
        {#if servicos.rotina && aoNovoServico && eventoDoDia}
            <!-- Diário de rotina do dia: abre com o curso da agenda e o dia marcados. -->
            <div class="gs-cal-dia-cabecalho">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-haspopup="dialog"
                    onclick={() => aoNovoServico('rotina', eventoDoDia)}>
                    <CalendarEditOutline /> Novo diário de rotina</button>
            </div>
        {/if}
        {#if doDia.eventos.length === 0}
            <p class="sys-vazio">Nenhuma instrução neste dia com os filtros escolhidos.</p>
        {:else}
            <!-- Uma coluna por agenda, cada uma com a linha do tempo das suas instruções. -->
            <div class="gs-cal-agendas">
                {#each agendasDoDia as grupo (grupo.id)}
                    <section class="gs-cal-agenda">
                        <h6 class="gs-cal-agenda-titulo" id={grupo.id}>
                            <CalendarMonthOutline /> {grupo.agenda}
                            <span class="sys-muted">{grupo.itens.length} instrução(ões)</span>
                        </h6>
                        <ol class="gs-cal-linha-tempo" aria-labelledby={grupo.id}>
                        {#each grupo.itens as item (item.eventoid)}
                            {@const status = statusDiario(item)}
                            {@const podeNovaLista = servicos.listapresenca && (item.evento?.listaspresenca ?? 0) === 0}
                            {@const podeNovoDiario = servicos.diario && item.noPlano}
                            <li>
                                <span class="gs-cal-marco" class:gs-cal-ponto-fora={!item.noPlano} aria-hidden="true"></span>
                                <details class="gs-cal-evento">
                                    <summary>
                                        <span class="gs-cal-evento-hora"><ClockOutline /> {item.evento ? `${item.evento.starttime} – ${item.evento.endtime}` : SEM_DATA}</span>
                                        <span class="gs-cal-evento-corpo">
                                            <strong>{item.noPlano ? item.topicos.join(' / ') : 'Fora do plano'}</strong>
                                            {#if item.evento?.reprogramadode?.length}
                                                <span><Selo tom="info" tamanho="sm">Reprogramado de {item.evento.reprogramadode.join(', ')}</Selo></span>
                                            {/if}
                                            {#if item.evento?.reprogramadopara?.length}
                                                <span><Selo tom="aviso" tamanho="sm">Reprogramado para {item.evento.reprogramadopara.join(', ')}</Selo></span>
                                            {/if}
                                            {#if totalDivergencias(item) > 0}
                                                <span><Selo tom="aviso" tamanho="sm">Diverge do cronograma de aprendizagem da turma ({totalDivergencias(item)})</Selo></span>
                                            {/if}
                                            <span class="sys-muted">{item.evento?.nome ?? 'Instrução que saiu da programação'}</span>
                                            {#each item.ev.metodologiaids as id (id)}
                                                {@const m = metodologiaPorId.get(id)}
                                                {#if m}<span class="gs-cal-linha-info"><UsersGroupOutline /> {comSigla(m.titulo, m.sigla)}</span>{/if}
                                            {/each}
                                            {#each item.ev.conteudoids as id (id)}
                                                <span class="gs-cal-linha-info"><FileLinesOutline /> {conteudoPorId.get(id)?.titulo ?? SEM_DATA}</span>
                                            {/each}
                                            {#each item.avaliacaoids as avId (avId)}
                                                {@const av = avaliacaoPorId.get(avId)}
                                                {#if av}
                                                    <span class="gs-cal-linha-info gs-cal-linha-avaliacao">
                                                        <FlaskOutline />
                                                        <strong>{av.titulo}</strong>
                                                        {#if av.modalidade}
                                                            <Selo tom="info" tamanho="sm">{av.modalidade}</Selo>
                                                        {/if}
                                                    </span>
                                                {/if}
                                            {/each}
                                        </span>
                                        <span class="gs-cal-evento-seta" aria-hidden="true"><ChevronRightOutline /></span>
                                    </summary>
                                    <div class="gs-cal-evento-detalhe">
                                        {#if item.evento}
                                            {@const lista = statusLista(item)}
                                            <p class="gs-cal-evento-status">
                                                Lista de presença:
                                                <Selo tom={lista.tom} tamanho="sm">{lista.rotulo}</Selo>
                                                {#if comDiscente && item.ev.presenca === 'P'}
                                                    <Selo tom="sucesso" tamanho="sm">Presente</Selo>
                                                {:else if comDiscente && item.ev.presenca === 'A'}
                                                    <Selo tom="erro" tamanho="sm">Ausente</Selo>
                                                {/if}
                                            </p>
                                        {/if}
                                        {#if item.noPlano}
                                            <p class="gs-cal-evento-status">
                                                Diário de aprendizagem:
                                                <Selo tom={status.tom} tamanho="sm">{status.rotulo}</Selo>
                                            </p>
                                        {/if}
                                        {#if item.evento && aoNovoServico && (podeNovaLista || podeNovoDiario)}
                                            <div class="gs-cal-evento-acoes">
                                                {#if podeNovaLista}
                                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-haspopup="dialog"
                                                        onclick={() => aoNovoServico('listapresenca', item.eventoid)}>
                                                        <ClipboardListOutline /> Nova lista de presença</button>
                                                {/if}
                                                {#if podeNovoDiario}
                                                    <button type="button" class="sys-botao sys-botao-primario sys-botao-sm" aria-haspopup="dialog"
                                                        onclick={() => aoNovoServico('diario', item.eventoid)}>
                                                        <PenOutline /> Novo diário de aprendizagem</button>
                                                {/if}
                                            </div>
                                        {/if}
                                        {#if comDiscente && item.noPlano && (item.ev.discente || (podeEditar && item.ev.presenca))}
                                            <div class="gs-cal-evento-discente">
                                                <p class="sys-cartao-titulo">Cronograma de aprendizagem do discente na instrução{item.ev.presenca === 'A' ? ' (ausente na lista de presença)' : ''}</p>
                                                {#if item.ev.discente}
                                                    <dl>
                                                        <dt>Observações</dt>
                                                        <dd>{item.ev.discente.observacao || SEM_DATA}</dd>
                                                        <dt>Fatos observados</dt>
                                                        <dd>{item.ev.discente.fatos.map((f) => f.sigla ? `${f.sigla} — ${f.title}` : f.title).join(', ') || SEM_DATA}</dd>
                                                        <dt>Metodologias</dt>
                                                        <dd>{item.ev.discente.metodologias.map((m) => m.title).join(', ') || SEM_DATA}</dd>
                                                        <dt>Ementas</dt>
                                                        <dd>{item.ev.discente.ementas.map((e) => e.title).join(', ') || SEM_DATA}</dd>
                                                        <dt>Conteúdos curriculares</dt>
                                                        <dd>{item.ev.discente.conteudos.map((c) => c.title).join(', ') || SEM_DATA}</dd>
                                                    </dl>
                                                    {@render quadroDivergencias(divergencias(item))}
                                                    <p class="sys-muted">Registrado por {item.ev.discente.registradopor || SEM_DATA} em {dataCurta(item.ev.discente.timemodified)}.</p>
                                                {:else}
                                                    <p class="sys-muted">O diário de aprendizagem ainda não foi registrado para este discente nesta instrução.</p>
                                                {/if}
                                                {#if podeEditar && edicaoEventoid !== item.eventoid}
                                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                        onclick={() => aoEditarObservacao?.(item.eventoid, item.ev.discente)}>
                                                        <EditOutline /> {item.ev.discente ? 'Editar observações e fatos' : 'Registrar observações e fatos'}</button>
                                                {/if}
                                                {@render formObservacao?.({ eventoid: item.eventoid })}
                                            </div>
                                        {/if}
                                        {#if !item.noPlano}
                                            <p class="sys-muted">Instrução da unidade didática que nenhum tópico do plano trabalha.</p>
                                        {/if}
                                    </div>
                                </details>
                            </li>
                        {/each}
                    </ol>
                    </section>
                {/each}
            </div>
        {/if}
        </div>
    </section>

    <!-- Legenda. -->
    <section class="gs-cal-cartao gs-cal-legenda" aria-label="Legenda do calendário">
        <strong>Legenda:</strong>
        <span><span class="gs-cal-ponto"></span> Instrução (aula/atividade)</span>
        <span><span class="gs-cal-ponto gs-cal-ponto-fora"></span> Outra atividade</span>
        <span class="gs-cal-av"><FlaskOutline /> <span>Avaliação</span></span>
        <span class="gs-cal-ok"><CheckCircleOutline /> <span>Concluído</span></span>
    </section>
</div>
{/if}

{#if aba === 'avaliacoes'}
<div class="gs-cal-painel" role="tabpanel" id="gs-cal-painel-avaliacoes" aria-labelledby="gs-cal-aba-avaliacoes" tabindex="0">
    <!-- Avaliações no mês. -->
    <section class="gs-cal-cartao" aria-labelledby="gs-cal-av-titulo">
        <h5 class="gs-cal-cartao-titulo gs-cal-titulo-grande">
            <span class="gs-cal-av"><FlaskOutline /></span> <span id="gs-cal-av-titulo">Avaliações no mês</span>
            <span class="gs-cal-contador gs-cal-contador-av">{avaliacoesDoMes.length}</span>
        </h5>
        <div class="gs-cal-acordeao-corpo">
        <ul class="gs-cal-itens">
            {#each avaliacoesDoMes as a (`${a.id}-${a.eventoid}`)}
                <li>
                    <button type="button" class="gs-cal-item" onclick={() => mostrarNoCalendario(a.iso)}
                        aria-label={`${a.titulo}, ${dataIso(a.iso)}: mostrar no calendário`}>
                        <strong><ClipboardCheckOutline /> {a.titulo}</strong>
                        <span><CalendarMonthOutline /> {dataIso(a.iso)}</span>
                        <span><ClockOutline /> {a.starttime && a.endtime ? `${a.starttime} – ${a.endtime}` : SEM_DATA}</span>
                        <ChevronRightOutline />
                    </button>
                    {#if a.modalidade || a.agenda || a.eventoNome}
                        <p class="sys-muted gs-cal-item-nota">
                            {[a.modalidade, a.agenda, a.eventoNome].filter(Boolean).join(' · ')}
                        </p>
                    {/if}
                </li>
            {:else}
                <li class="sys-muted">Nenhuma avaliação com data neste mês.</li>
            {/each}
        </ul>
        </div>
    </section>
</div>
{/if}

{#if aba === 'customizacao'}
<div class="gs-cal-painel" role="tabpanel" id="gs-cal-painel-customizacao" aria-labelledby="gs-cal-aba-customizacao" tabindex="0">
    <!-- Divergências do diário do discente com o cronograma de aprendizagem da turma. -->
    <section class="gs-cal-cartao" aria-labelledby="gs-cal-div-titulo">
        <h5 class="gs-cal-cartao-titulo gs-cal-titulo-grande">
            <span class="gs-cal-div"><ExclamationCircleOutline /></span> <span id="gs-cal-div-titulo">Customização do cronograma de aprendizagem</span>
            {#if comDiscente}<span class="gs-cal-contador gs-cal-contador-div">{eventosDivergentes.length}</span>{/if}
        </h5>
        <div class="gs-cal-acordeao-corpo">
        {#if !comDiscente}
            <p class="sys-muted">Escolha um discente para comparar o diário de aprendizagem com o cronograma de aprendizagem da turma.</p>
        {:else if eventosDivergentes.length === 0}
            <p class="sys-muted">O diário de aprendizagem do discente segue o cronograma de aprendizagem da turma em todas as instruções.</p>
        {:else}
            <ul class="gs-cal-itens">
                {#each eventosDivergentes as item (item.eventoid)}
                    <li>
                        <details class="gs-cal-div-evento">
                            <summary>
                                <strong>{dataIso(item.iso)}</strong>
                                <span>{item.evento ? `${item.evento.starttime}–${item.evento.endtime}` : ''} · {item.evento?.nome ?? ''}</span>
                                <Selo tom="aviso" tamanho="sm">{totalDivergencias(item)}</Selo>
                            </summary>
                            {@render quadroDivergencias(divergencias(item))}
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                onclick={() => mostrarNoCalendario(item.iso)}>Mostrar no calendário</button>
                        </details>
                    </li>
                {/each}
            </ul>
        {/if}
        </div>
    </section>
</div>
{/if}

{#if aba === 'conteudos'}
<div class="gs-cal-painel" role="tabpanel" id="gs-cal-painel-conteudos" aria-labelledby="gs-cal-aba-conteudos" tabindex="0">
    <!-- Conteúdos da unidade com o progresso. -->
    <section class="gs-cal-cartao" aria-labelledby="gs-cal-conteudos">
        <h5 class="gs-cal-cartao-titulo gs-cal-titulo-grande">
            <LayersOutline /> <span id="gs-cal-conteudos">{tituloConteudos}</span>
            <span class="gs-cal-acordeao-total sys-muted">
                {plano.ementas.length} ementa(s) · {plano.ementas.reduce((total, ementa) => total + ementa.conteudos.length, 0)} conteúdo(s)
            </span>
        </h5>
        <div class="gs-cal-acordeao-corpo">
        {#if comDiscente}
            <p class="sys-muted gs-cal-nota">Progresso: instruções do conteúdo com o diário do discente registrado.</p>
        {/if}
        {#if plano.ementas.length === 0}
            <p class="sys-vazio">A unidade didática não tem ementas cadastradas.</p>
        {/if}
        <div class="gs-arv-ementas">
            {#each plano.ementas as ementa (ementa.id)}
                {@const linhas = linhasArvore(ementa.conteudos)}
                <section class="gs-arv-ementa" aria-labelledby={`gs-arv-ementa-${ementa.id}`}>
                    <header class="gs-arv-ementa-cabecalho">
                        <FileLinesOutline />
                        <h6 id={`gs-arv-ementa-${ementa.id}`}>{ementa.titulo}</h6>
                        <span class="gs-arv-nivel" title="Nível de complexidade: posição da ementa na unidade didática, conforme o currículo">
                            Nível {ementa.nivel}</span>
                        {#if comDiscente}
                            <Selo tom={tomSituacao(ementa.situacao)} tamanho="sm">{rotuloSituacao(ementa.situacao)}</Selo>
                        {:else}
                            <span class="sys-muted gs-arv-instrucoes">{ementa.eventos} instrução(ões)</span>
                        {/if}
                    </header>
                    {#if linhas.length === 0}
                        <p class="sys-vazio gs-arv-vazio">A ementa não tem conteúdos curriculares.</p>
                    {:else}
                        <!-- A ordem da lista (e a leitura em voz) segue o nível; o desenho
                             da árvore é só visual. -->
                        <ol class="gs-arv" aria-label={`Conteúdos de ${ementa.titulo}, por nível de complexidade`}>
                            {#each linhas as linha, l (l)}
                                {#if l > 0}
                                    <li class="gs-arv-conector" aria-hidden="true">
                                        <svg viewBox="0 0 100 20" preserveAspectRatio="none">
                                            <path d={conector(linhas[l - 1].length, linha.length)} />
                                        </svg>
                                    </li>
                                {/if}
                                <li class="gs-arv-linha" style:--gs-arv-colunas={linha.length}>
                                    <ol class="gs-arv-linha-itens">
                                        {#each linha as conteudo (conteudo.id)}
                                            {@const p = progresso(conteudo.id)}
                                            <li class="gs-arv-no" class:gs-arv-no-pai={l > 0}
                                                class:gs-arv-no-filho={l < linhas.length - 1}>
                                                <FileLinesOutline />
                                                <span class="gs-arv-no-corpo">
                                                    <span class="gs-arv-nivel"
                                                        title="Nível de complexidade: posição do conteúdo na ementa, conforme o currículo">
                                                        Nível {conteudo.nivel}</span>
                                                    <span class="gs-arv-no-titulo">{conteudo.titulo}</span>
                                                    <span class="gs-arv-no-progresso">
                                                        <span class="gs-cal-medidor" role="progressbar" aria-valuemin="0"
                                                            aria-valuemax="100" aria-valuenow={p.pct}
                                                            aria-label={`Progresso de ${conteudo.titulo}`}
                                                            title={`${p.feitos} de ${p.total} instrução(ões)`}>
                                                            <span style:width={`${p.pct}%`}></span>
                                                        </span>
                                                        <span class="gs-cal-pct">{p.pct}%</span>
                                                    </span>
                                                </span>
                                            </li>
                                        {/each}
                                    </ol>
                                </li>
                            {/each}
                        </ol>
                    {/if}
                </section>
            {/each}
        </div>
        </div>
    </section>
</div>
{/if}

{#if aba === 'competencias'}
<div class="gs-cal-painel" role="tabpanel" id="gs-cal-painel-competencias" aria-labelledby="gs-cal-aba-competencias" tabindex="0">
    <section class="gs-cal-cartao" aria-labelledby="gs-cal-competencias">
        <h5 class="gs-cal-cartao-titulo gs-cal-titulo-grande">
            <BadgeCheckOutline /> <span id="gs-cal-competencias">Competências do perfil do curso</span>
            <span class="gs-cal-acordeao-total sys-muted">
                {perfis.reduce((total, perfil) => total + perfil.competencias.length, 0)} competência(s)
            </span>
        </h5>
        <div class="gs-cal-acordeao-corpo">
            {#if exploradorUrl && configApi}
                <!-- Abre o Explorador de competências num modal, já no curso, currículo,
                     unidade e nas competências dos conteúdos da unidade. -->
                <div class="gs-cal-dia-cabecalho">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" aria-haspopup="dialog"
                        onclick={abrirExplorador}>
                        <ShareNodesOutline /> Abrir no Explorador de competências</button>
                </div>
            {/if}
            {#if perfis.length === 0}
                <p class="sys-vazio">O vínculo do curso não tem perfil por competências.</p>
            {/if}
            {#each perfis as perfil (perfil.id)}
                <section class="gs-comp-perfil" aria-labelledby={`gs-comp-perfil-${perfil.id}`}>
                    <h6 id={`gs-comp-perfil-${perfil.id}`}>{comSigla(perfil.titulo, perfil.sigla)}</h6>
                    {#if perfil.competencias.length === 0}
                        <p class="sys-vazio">O perfil não tem competências ativas.</p>
                    {:else}
                        <ul class="gs-comp-lista">
                            {#each perfil.competencias as c (c.id)}
                                {@const pct = c.curso.percentual}
                                <li class="gs-comp-item">
                                    <span class="gs-comp-titulo" title={c.descricao || undefined}>{comSigla(c.titulo, c.sigla)}</span>
                                    <span class="gs-arv-no-progresso">
                                        <span class="gs-cal-medidor" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                                            aria-valuenow={pct ?? 0} aria-label={`Conclusão de ${c.titulo}`}>
                                            <span style:width={`${pct ?? 0}%`}></span>
                                        </span>
                                        <span class="gs-cal-pct">{pct === null ? SEM_DATA : `${pct}%`}</span>
                                    </span>
                                    <span class="sys-muted gs-comp-detalhe">
                                        {#if c.curso.conteudos === 0}
                                            Nenhum conteúdo curricular do curso desenvolve a competência.
                                        {:else if c.curso.concluidos !== null}
                                            {c.curso.concluidos} de {c.curso.conteudos} conteúdo(s) no curso
                                        {:else}
                                            {c.curso.conteudos} conteúdo(s) no curso
                                        {/if}
                                        {#if c.unidade.conteudos > 0}
                                            · nesta unidade: {c.unidade.percentual ?? 0}%
                                            ({c.unidade.concluidos !== null ? `${c.unidade.concluidos} de ` : ''}{c.unidade.conteudos})
                                        {/if}
                                    </span>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            {/each}
        </div>
    </section>
</div>
{/if}

{#snippet quadroDivergencias(lista: Divergencia[])}
    {#if lista.length > 0}
        <div class="gs-cal-divergencias" role="note">
            <p class="sys-label">Diferenças em relação ao cronograma de aprendizagem da turma</p>
            {#each lista as d (d.rotulo)}
                <div class="gs-cal-div-grupo">
                    <span class="gs-cal-div-rotulo">{d.rotulo}</span>
                    <span class="gs-cal-div-itens">
                        {#each d.fora as nome (nome)}
                            <span class="gs-cal-div-item gs-cal-div-fora" title="Registrado para o discente, fora do cronograma de aprendizagem da turma">+ {nome}</span>
                        {/each}
                        {#each d.retirados as nome (nome)}
                            <span class="gs-cal-div-item gs-cal-div-retirado" title="Previsto no cronograma de aprendizagem da turma e não registrado para o discente">− {nome}</span>
                        {/each}
                    </span>
                </div>
            {/each}
            <p class="sys-muted gs-cal-div-legenda">
                <span class="gs-cal-div-item gs-cal-div-fora">+</span> fora do cronograma de aprendizagem da turma ·
                <span class="gs-cal-div-item gs-cal-div-retirado">−</span> previsto na turma e não registrado para o discente
            </p>
        </div>
    {/if}
{/snippet}

<!-- Explorador de competências embutido (modal central, §6): o mesmo componente da
     Gestão curricular, já filtrado na unidade. -->
{#if exploradorAberto && configApi}
    <dialog class="sys-caixa-dialogo gs-modal-explorador" bind:this={dialogoExplorador}
        aria-labelledby="gs-cal-explorador-titulo" onclose={aoFecharExplorador}>
        <div class="sys-painel-cabecalho sys-faixa-escura">
            <h2 id="gs-cal-explorador-titulo">Explorador de competências</h2>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharExplorador}>Fechar</button>
        </div>
        <div class="sys-cartao-corpo sys-dialogo-corpo">
            <ExploradorFormacao config={{ section: configApi.section, sesskey: configApi.sesskey, apiUrl: configApi.apiUrl }}
                filtrosIniciais={filtrosExplorador} naPagina />
        </div>
    </dialog>
{/if}

<style>
    /* Modal do Explorador: quase a tela toda, para o canvas do grafo. */
    .gs-modal-explorador {
        width: min(1320px, calc(100vw - 2rem));
        max-width: none;
        height: calc(100vh - 2rem);
        max-height: none;
    }
    .gs-modal-explorador .sys-dialogo-corpo {
        overflow: auto;
    }
    /* Cores do calendário, só pelos tokens do tema. */
    .gs-cal-cabecalho,
    .gs-cal-painel,
    .gs-cal-cartao {
        --gs-cal-evento: color-mix(in srgb, var(--sys-acento) 32%, var(--sys-superficie));
        --gs-cal-avaliacao: color-mix(in srgb, var(--sys-brand) 55%, var(--color-error));
        --gs-cal-prazo: var(--sys-laranja);
        --gs-cal-ok: var(--color-success);
    }

    /* Cabeçalho. */
    .gs-cal-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.8rem 1.1rem;
    }
    .gs-cal-cabecalho-texto {
        min-width: 0;
    }
    .gs-cal-cabecalho h4 {
        margin: 0;
        font-size: 1.6rem;
        font-weight: 700;
        color: var(--sys-brand);
    }
    .gs-cal-cabecalho p {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0.15rem 0 0;
        color: var(--sys-texto);
    }
    .gs-cal-sep {
        color: var(--sys-muted);
    }
    .gs-cal-discente {
        margin-left: auto;
        min-width: 16rem;
    }

    /* Grades. */
    .gs-cal-topo {
        display: grid;
        grid-template-columns: minmax(15rem, 20rem) minmax(0, 1fr);
        gap: 0.9rem;
        align-items: start;
    }
    @media (max-width: 900px) {
        .gs-cal-topo {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    .gs-cal-coluna {
        display: grid;
        gap: 0.9rem;
        min-width: 0;
    }

    /* Cartões. */
    .gs-cal-cartao {
        min-width: 0;
        margin: 0;
        padding: 0 0 0.9rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
        overflow: hidden;
    }
    .gs-cal-cartao > :not(.gs-cal-cartao-titulo) {
        margin-left: 1rem;
        margin-right: 1rem;
    }
    .gs-cal-dia-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-cal-cartao-titulo {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        width: 100%;
        margin: 0 0 0.8rem;
        padding: 0.7rem 1rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 1px solid var(--color-base-300);
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-cal-cartao-titulo :global(svg) {
        width: 1.35rem;
        height: 1.35rem;
        color: var(--sys-brand);
    }
    .gs-cal-titulo-grande {
        font-size: 1.15rem;
    }
    .gs-cal-acordeao-corpo {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
    }
    .gs-cal-acordeao-total {
        margin-left: auto;
        font-size: 0.82rem;
        font-weight: 500;
    }
    /* Abas e painéis. */
    .gs-cal-abas {
        margin: 0.25rem 0 0;
    }
    .gs-cal-aba-total {
        min-width: 1.4rem;
        padding: 0 0.35rem;
        border-radius: 999px;
        background: var(--sys-fundo-subtil);
        color: var(--sys-texto);
        font-size: 0.75rem;
        text-align: center;
    }
    .gs-cal-painel {
        display: grid;
        gap: 0.9rem;
        min-width: 0;
    }
    .gs-cal-painel:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-cal-nota {
        margin-top: 0.5rem;
        margin-bottom: 0;
        font-size: 0.82rem;
    }

    /* Tons dos ícones. */
    .gs-cal-ok :global(svg) {
        color: var(--gs-cal-ok);
    }
    .gs-cal-info :global(svg) {
        color: var(--color-info);
    }
    .gs-cal-prazo :global(svg),
    .gs-cal-prazo {
        color: var(--gs-cal-prazo);
    }
    .gs-cal-av :global(svg),
    .gs-cal-av {
        color: var(--gs-cal-avaliacao);
    }

    /* Progresso da unidade. */
    .gs-cal-progresso {
        display: flex;
        align-items: center;
        gap: 1rem;
    }
    .gs-cal-anel {
        --pct: 0%;
        display: grid;
        place-items: center;
        width: 7rem;
        height: 7rem;
        flex: none;
        border-radius: 50%;
        background: conic-gradient(var(--gs-cal-ok) var(--pct), var(--color-base-300) 0);
    }
    .gs-cal-anel span {
        display: grid;
        place-items: center;
        width: 5.3rem;
        height: 5.3rem;
        border-radius: 50%;
        background: var(--sys-superficie);
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-cal-resumo {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
        flex: 1;
        font-size: 0.9rem;
    }
    .gs-cal-resumo li {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-cal-resumo strong {
        margin-left: auto;
    }
    .gs-cal-resumo :global(svg) {
        width: 1.15rem;
        height: 1.15rem;
    }

    /* Filtros. */
    .gs-cal-filtros label {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        margin-top: 0.35rem;
        margin-bottom: 0.35rem;
        cursor: pointer;
    }
    .gs-cal-filtros input {
        width: 1.1rem;
        height: 1.1rem;
        accent-color: var(--sys-brand);
    }
    .gs-cal-filtros legend {
        float: left;
    }

    /* Calendário. */
    .gs-cal-calendario {
        padding-top: 0.8rem;
    }
    .gs-cal-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem 1rem;
        margin-bottom: 0.8rem;
    }
    .gs-cal-seta {
        display: inline-grid;
        place-items: center;
        width: 2.4rem;
        height: 2.4rem;
        border: 0;
        border-radius: 50%;
        background: var(--sys-fundo-subtil);
        color: var(--sys-brand);
        cursor: pointer;
    }
    .gs-cal-seta:focus-visible,
    .gs-cal-vistas button:focus-visible,
    .gs-cal-dia:focus-visible,
    .gs-cal-item:focus-visible,
    .gs-cal-lista-dia:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-cal-mes {
        min-width: 11rem;
        text-align: center;
        font-size: 1.45rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-cal-vistas {
        display: inline-flex;
        margin-left: auto;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        overflow: hidden;
    }
    .gs-cal-vistas button {
        padding: 0.4rem 1.1rem;
        border: 0;
        background: var(--sys-superficie);
        color: var(--sys-texto);
        cursor: pointer;
    }
    .gs-cal-vistas button[aria-pressed='true'] {
        background: var(--sys-brand);
        color: #fff;
    }
    .gs-cal-grade {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        overflow: hidden;
    }
    .gs-cal-linha {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }
    .gs-cal-semana {
        padding: 0.45rem 0;
        background: var(--sys-fundo-subtil);
        text-align: center;
        font-weight: 600;
        color: var(--sys-texto);
    }
    .gs-cal-celula {
        min-height: 3.8rem;
        padding: 0.3rem;
        border-top: 1px solid var(--color-base-300);
        border-left: 1px solid var(--color-base-300);
    }
    .gs-cal-celula:first-child {
        border-left: 0;
    }
    .gs-cal-dia {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.15rem;
        width: 100%;
        height: 100%;
        min-height: 3.2rem;
        padding: 0.25rem;
        border: 2px solid transparent;
        border-radius: var(--sys-raio);
        background: transparent;
        color: var(--sys-texto);
        cursor: pointer;
    }
    .gs-cal-dia:hover {
        background: var(--sys-fundo-subtil);
    }
    .gs-cal-numero {
        font-size: 1rem;
    }
    .gs-cal-marcas {
        display: inline-grid;
        place-items: center;
        min-height: 1.1rem;
    }
    .gs-cal-marcas :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
    }
    .gs-cal-dia-evento {
        background: var(--gs-cal-evento);
    }
    .gs-cal-dia-concluido {
        background: color-mix(in srgb, var(--gs-cal-ok) 30%, var(--sys-superficie));
    }
    .gs-cal-dia-concluido .gs-cal-marcas :global(svg) {
        color: var(--gs-cal-ok);
    }
    .gs-cal-dia-avaliacao {
        background: color-mix(in srgb, var(--gs-cal-avaliacao) 16%, var(--sys-superficie));
    }
    .gs-cal-dia-avaliacao .gs-cal-marcas :global(svg) {
        color: var(--gs-cal-avaliacao);
    }
    .gs-cal-dia-hoje .gs-cal-numero {
        font-weight: 700;
        text-decoration: underline;
    }
    .gs-cal-dia-outro-mes {
        opacity: 0.6;
    }
    .gs-cal-dia[aria-pressed='true'] {
        border-color: var(--sys-brand);
    }
    .gs-cal-grade-semana .gs-cal-celula {
        min-height: 9rem;
    }
    .gs-cal-semana-item {
        width: 100%;
        font-size: 0.72rem;
        text-align: left;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gs-cal-ponto {
        display: inline-block;
        width: 0.65rem;
        height: 0.65rem;
        border-radius: 50%;
        background: var(--sys-brand);
        flex: none;
    }
    .gs-cal-ponto-fora {
        background: var(--sys-muted);
    }

    /* Vista Lista. */
    .gs-cal-lista,
    .gs-cal-itens {
        list-style: none;
        margin-top: 0;
        margin-bottom: 0;
        padding: 0;
    }
    .gs-cal-lista {
        display: grid;
        gap: 0.4rem;
    }
    .gs-cal-lista-dia {
        display: grid;
        grid-template-columns: 7rem minmax(0, 1fr);
        gap: 0.8rem;
        width: 100%;
        padding: 0.5rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        text-align: left;
        cursor: pointer;
    }
    .gs-cal-lista-dia[aria-pressed='true'] {
        border-color: var(--sys-brand);
        background: var(--sys-fundo-subtil);
    }
    .gs-cal-lista-dia > span {
        display: grid;
        gap: 0.2rem;
    }
    .gs-cal-lista-item {
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-cal-lista-item :global(svg) {
        width: 1rem;
        height: 1rem;
    }

    /* Instruções do dia: uma coluna por agenda. */
    .gs-cal-agendas {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr));
        gap: 0.9rem;
        align-items: start;
        min-width: 0;
    }
    .gs-cal-agenda {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
        padding: 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-cal-agenda-titulo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
        margin: 0;
        padding-bottom: 0.45rem;
        border-bottom: 2px solid var(--sys-acento);
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-brand);
    }
    .gs-cal-agenda-titulo :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
    }
    .gs-cal-agenda-titulo .sys-muted {
        margin-left: auto;
        font-size: 0.78rem;
        font-weight: 500;
    }
    /* Na coluna estreita o horário vai para cima do corpo do card. */
    .gs-cal-agenda .gs-cal-evento > summary {
        flex-wrap: wrap;
        gap: 0.35rem 0.8rem;
    }

    /* Eventos do dia. */
    .gs-cal-linha-tempo {
        list-style: none;
        margin-top: 0;
        margin-bottom: 0;
        padding: 0 0 0 1.8rem;
        display: grid;
        gap: 0.7rem;
        position: relative;
    }
    .gs-cal-linha-tempo::before {
        content: '';
        position: absolute;
        left: 0.55rem;
        top: 1.2rem;
        bottom: 1.2rem;
        width: 2px;
        background: var(--sys-brand);
    }
    .gs-cal-linha-tempo > li {
        position: relative;
        min-width: 0;
    }
    .gs-cal-marco {
        position: absolute;
        left: -1.6rem;
        top: 0.9rem;
        width: 0.95rem;
        height: 0.95rem;
        border-radius: 50%;
        background: var(--sys-brand);
    }
    .gs-cal-evento {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-cal-evento > summary {
        display: flex;
        align-items: flex-start;
        gap: 1rem;
        padding: 0.65rem 0.9rem;
        cursor: pointer;
        list-style: none;
    }
    .gs-cal-evento > summary::-webkit-details-marker {
        display: none;
    }
    .gs-cal-evento-hora {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        white-space: nowrap;
        font-weight: 600;
    }
    .gs-cal-evento-hora :global(svg),
    .gs-cal-linha-info :global(svg),
    .gs-cal-item :global(svg) {
        width: 1.05rem;
        height: 1.05rem;
        color: var(--sys-muted);
        flex: none;
    }
    .gs-cal-evento-corpo {
        display: grid;
        gap: 0.2rem;
        flex: 1;
        min-width: 0;
    }
    .gs-cal-linha-info {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.88rem;
    }
    .gs-cal-linha-avaliacao :global(svg) {
        color: var(--gs-cal-avaliacao);
    }
    .gs-cal-evento-seta {
        align-self: center;
        transition: transform 0.15s;
    }
    .gs-cal-evento[open] .gs-cal-evento-seta {
        transform: rotate(90deg);
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-cal-evento-seta {
            transition: none;
        }
    }
    .gs-cal-evento-detalhe {
        display: grid;
        gap: 0.5rem;
        justify-items: start;
        padding: 0.6rem 0.9rem 0.8rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-cal-evento-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .gs-cal-evento-status {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
        margin: 0;
    }
    .gs-cal-evento-discente {
        width: 100%;
        padding: 0.5rem 0.7rem;
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-cal-evento-discente dl {
        display: grid;
        grid-template-columns: max-content 1fr;
        gap: 0.2rem 0.8rem;
        margin: 0.4rem 0;
    }
    .gs-cal-evento-discente dt {
        font-weight: 600;
    }
    .gs-cal-evento-discente dd {
        margin: 0;
    }

    /* Divergências com o cronograma de aprendizagem da turma (cores só pelos tokens do tema). */
    .gs-cal-div :global(svg) {
        color: var(--color-warning);
    }
    .gs-cal-contador-div {
        background: color-mix(in srgb, var(--color-warning) 20%, var(--sys-superficie));
        color: var(--sys-texto);
    }
    .gs-cal-divergencias {
        display: grid;
        gap: 0.3rem;
        width: 100%;
        margin: 0.4rem 0;
        padding: 0.5rem 0.6rem;
        border: 1px solid color-mix(in srgb, var(--color-warning) 55%, transparent);
        border-radius: var(--sys-raio);
        background: color-mix(in srgb, var(--color-warning) 8%, var(--sys-superficie));
    }
    .gs-cal-divergencias p {
        margin: 0;
    }
    .gs-cal-div-grupo {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem 0.6rem;
    }
    .gs-cal-div-rotulo {
        min-width: 10rem;
        font-weight: 600;
    }
    .gs-cal-div-itens {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    .gs-cal-div-item {
        padding: 0.05rem 0.45rem;
        border-radius: 999px;
        font-size: 0.85rem;
    }
    .gs-cal-div-fora {
        background: color-mix(in srgb, var(--sys-acento) 30%, var(--sys-superficie));
        color: var(--sys-brand);
    }
    .gs-cal-div-retirado {
        background: color-mix(in srgb, var(--color-error) 14%, var(--sys-superficie));
        color: var(--color-error);
        text-decoration: line-through;
    }
    .gs-cal-div-legenda {
        font-size: 0.8rem;
    }
    .gs-cal-div-evento {
        padding: 0.45rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-cal-div-evento > summary {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.3rem 0.7rem;
        cursor: pointer;
    }

    /* Avaliações. */
    .gs-cal-contador {
        display: inline-grid;
        place-items: center;
        min-width: 1.7rem;
        height: 1.7rem;
        padding: 0 0.4rem;
        border-radius: 999px;
        font-size: 0.9rem;
    }
    .gs-cal-contador-av {
        background: color-mix(in srgb, var(--gs-cal-avaliacao) 18%, var(--sys-superficie));
        color: var(--gs-cal-avaliacao);
    }
    .gs-cal-itens {
        display: grid;
        gap: 0.4rem;
    }
    .gs-cal-item {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem 1rem;
        width: 100%;
        padding: 0.55rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        text-align: left;
        cursor: pointer;
    }
    .gs-cal-item > span,
    .gs-cal-item > strong {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-cal-item > :global(svg:last-child) {
        margin-left: auto;
    }
    .gs-cal-item-nota {
        margin: 0.15rem 0 0 0.8rem;
        font-size: 0.8rem;
    }

    /* Legenda. */
    .gs-cal-legenda {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem 1.8rem;
        padding: 0.7rem 1rem;
    }
    .gs-cal-legenda > * {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        margin: 0 !important;
    }
    .gs-cal-legenda > span > span:not(.gs-cal-ponto) {
        color: var(--sys-texto);
    }
    .gs-cal-legenda :global(svg) {
        width: 1.2rem;
        height: 1.2rem;
    }

    /* Competências do perfil do curso, com a conclusão. */
    .gs-comp-perfil {
        display: grid;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-comp-perfil + .gs-comp-perfil {
        margin-top: 1rem;
    }
    .gs-comp-perfil h6 {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-comp-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr));
        gap: 0.6rem;
    }
    .gs-comp-item {
        display: grid;
        gap: 0.3rem;
        min-width: 0;
        padding: 0.6rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
    }
    .gs-comp-titulo {
        font-size: 0.92rem;
        font-weight: 650;
        color: var(--sys-texto);
        overflow-wrap: anywhere;
    }
    .gs-comp-detalhe {
        font-size: 0.8rem;
    }

    /* Conteúdos da unidade: uma árvore por ementa (`Árvore de Conteúdos.png`). */
    .gs-arv-ementas {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr));
        gap: 1rem;
        min-width: 0;
    }
    .gs-arv-ementa {
        min-width: 0;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
        overflow: hidden;
    }
    .gs-arv-ementa-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem 0.6rem;
        padding: 0.65rem 0.9rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 1px solid var(--color-base-300);
    }
    .gs-arv-ementa-cabecalho h6 {
        flex: 1;
        min-width: 0;
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-arv-ementa-cabecalho :global(svg),
    .gs-arv-no > :global(svg) {
        width: 1.35rem;
        height: 1.35rem;
        color: var(--sys-brand);
        flex: none;
    }
    .gs-arv-nivel {
        font-size: 0.72rem;
        font-weight: 650;
        color: var(--sys-muted);
        white-space: nowrap;
    }
    .gs-arv-instrucoes {
        font-size: 0.82rem;
    }
    .gs-arv-vazio {
        margin: 0.9rem;
    }
    .gs-arv,
    .gs-arv-linha-itens {
        list-style: none;
        margin: 0;
        padding: 0;
    }
    /* Nível 1 embaixo (os menores níveis embaixo): a lista segue a ordem do nível
       (leitura em voz) e só o desenho é invertido; os conectores e os pontos também. */
    .gs-arv {
        display: flex;
        flex-direction: column-reverse;
        padding: 1.1rem 0.9rem;
    }
    .gs-arv-linha-itens {
        display: grid;
        grid-template-columns: repeat(var(--gs-arv-colunas), minmax(0, 1fr));
        gap: 1rem;
    }
    .gs-arv-conector svg {
        display: block;
        width: 100%;
        height: 2.2rem;
        overflow: visible;
        transform: scaleY(-1);
    }
    .gs-arv-conector path {
        fill: none;
        stroke: var(--sys-muted);
        stroke-width: 2;
        vector-effect: non-scaling-stroke;
    }
    .gs-arv-no {
        position: relative;
        justify-self: center;
        display: flex;
        align-items: center;
        gap: 0.7rem;
        width: 100%;
        max-width: 17rem;
        min-width: 0;
        padding: 0.65rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
    }
    /* Pontos de ligação no meio da borda (entrada embaixo, vinda do nível anterior;
       saída em cima, para o nível seguinte). */
    .gs-arv-no-pai::before,
    .gs-arv-no-filho::after {
        content: '';
        position: absolute;
        left: 50%;
        width: 0.5rem;
        height: 0.5rem;
        border-radius: 50%;
        background: var(--sys-muted);
        transform: translateX(-50%);
    }
    .gs-arv-no-pai::before {
        bottom: -0.25rem;
    }
    .gs-arv-no-filho::after {
        top: -0.25rem;
    }
    .gs-arv-no-corpo {
        display: grid;
        gap: 0.2rem;
        flex: 1;
        min-width: 0;
    }
    .gs-arv-no-titulo {
        font-size: 0.92rem;
        line-height: 1.3;
        color: var(--sys-texto);
        overflow-wrap: anywhere;
    }
    .gs-arv-no-progresso {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-arv-no-progresso .gs-cal-medidor {
        flex: 1;
        width: auto;
        min-width: 0;
    }
    .gs-cal-medidor {
        width: 8rem;
        height: 0.5rem;
        border-radius: 999px;
        background: var(--color-base-300);
        overflow: hidden;
        flex: none;
    }
    .gs-cal-medidor span {
        display: block;
        height: 100%;
        border-radius: 999px;
        background: var(--gs-cal-ok);
    }
    .gs-cal-pct {
        width: 2.8rem;
        text-align: right;
        font-variant-numeric: tabular-nums;
    }
</style>
