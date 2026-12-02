<script lang="ts">
    import PainelServico from './PainelServico.svelte';
    import type { Snippet } from 'svelte';
    import { BookOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Diário de aprendizagem (§11): edita o cronograma de aprendizagem dos
     * discentes da lista de presença dos eventos escolhidos — presentes e ausentes —,
     * informando a presença de cada um.
     *
     * - Sem modalidade, sem fluxo e sem registro próprio: escolhe o curso, as agendas
     *   e os eventos na **matriz agenda × evento** e abre o modal;
     * - só entram eventos com **lista de presença** (o evento sem lista fica
     *   bloqueado) e com designação em vigor e papel de docente na unidade didática;
     * - o modal mostra **os discentes da lista de presença**, presentes e ausentes
     *   (com o selo Presente/Ausente e o motivo
     *   da ausência) e, em cada um, o plano de
     *   aprendizagem do evento: observações, fatos observados, metodologias, ementas
     *   e conteúdos (iniciados com o cronograma de aprendizagem da turma) e a situação na unidade, nas
     *   ementas e nos conteúdos;
     * - **Salvar cronograma de aprendizagem** grava todos (`diario_salvar`); reabrir os
     *   mesmos eventos mostra o que foi gravado.
     */
    import { onMount, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { avisarPlanoAlterado, ouvirPlanoAlterado } from '../lib/planoAlterado';
    import { chaveDoDia } from '../lib/calendario';
    import { dataDoCalendario, hojeInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import AvisoSemPlano from './programacao/AvisoSemPlano.svelte';
    import MatrizSelecaoEventos from './programacao/MatrizSelecaoEventos.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import BarraProgramacao from './programacao/BarraProgramacao.svelte';
    import type { ResumoEventos } from './programacao/matriz';
    import PlanoEventosDiario, { type LinhaPlano } from './PlanoEventosDiario.svelte';
    import PlanoDiscenteDiario, { type SituacaoDiscentePlano } from './PlanoDiscenteDiario.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        Agenda,
        HorarioModalidade,
        ListaPresencaEventoMoodle,
        Opcao,
        SelecaoDiscenteDiario,
        RegistroLegenda,
    } from '../lib/types';

    interface Estudante {
        id: number;
        nome: string;
        email: string;
        username: string;
        /** Presença na lista dos eventos: 'P', 'A' ou '' (nenhuma lista o marca). */
        presenca?: string;
        /** Motivo da ausência ("SIGLA — Título"), quando há. */
        motivo?: string;
    }

    /** Plano gravado de um discente no evento (`diarios::formatar()`). */
    interface RegistroPlano {
        observacao: string;
        fatolegendaids: number[];
        metodologiaids: number[];
        ementaids: number[];
        conteudoids: number[];
    }

    let {
        config,
        aoSalvo,
        aoDetalharMetodologia,
        detalhe,
        aoModal = () => {},
        eventoInicial = null,
        aoEventoInicial = () => {},
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Abre o detalhe de uma metodologia (drawer da direita do App); sem ele, sem botão. */
        aoDetalharMetodologia?: (registro: { id: number; title: string }, gatilho: HTMLElement) => void;
        /** Detalhe da metodologia desenhado dentro do <dialog> (§12/§21). */
        detalhe?: Snippet;
        /** Avisa o App quando a camada modal abre/fecha (o detalhe muda de lugar). */
        aoModal?: (aberto: boolean) => void;
        /** Evento do link direto (`gestao.php?abrir=diario&eventoid=N`). */
        eventoInicial?: { eventoid: number; agendaid: number; data: string } | null;
        aoEventoInicial?: () => void;
    } = $props();

    let legendas = $state<RegistroLegenda[]>([]);
    let categorias = $state<{ id: number; tipo: string }[]>([]);
    let categoriaFatoExiste = $derived(categorias.some((categoria) => categoria.tipo === 'fatoobservado'));
    let agendas = $state<Agenda[]>([]);
    let modalidades = $state<HorarioModalidade[]>([]);
    let agendaids = $state<number[]>([]);
    // Cursos acadêmicos que o usuário pode diariar (`diario_cursos`, o recorte do
    // servidor): a gestão recebe todos; os demais, só os que têm unidade didática
    // com designação vigente. null = a leitura falhou (a lista fica sem filtro).
    let cursosPermitidos = $state<number[] | null>(null);
    // Opção "Sem designação vigente": só para quem é docente (papel de docente em
    // algum curso do Moodle). Marcada, o evento é liberado pelo papel de docente no
    // curso da unidade, sem a designação; o registro grava a opção e o docente.
    let ehDocente = $state(false);
    let nomeDocente = $state('');
    let semDesignacao = $state(false);

    /** Trocar a opção muda a regra da seleção: os eventos escolhidos saem. */
    function alternarSemDesignacao(marcado: boolean): void {
        semDesignacao = marcado;
        erro = '';
        diarioAberto = false;
        selecionados = [];
    }

    /** Unidades que liberam o evento na regra atual (designação ou só o papel de docente). */
    function unidadesLiberadas(evento: ListaPresencaEventoMoodle): number[] {
        return semDesignacao ? (evento.unidadespapel ?? []) : evento.unidadesdocente;
    }
    // Filtro das agendas pelo curso acadêmico da agenda: 0 = nenhum, -1 = sem curso.
    let cursoFiltro = $state(0);
    // Totais da semana da matriz: os indicadores da barra (desenho da Programação).
    let resumoSemana = $state<ResumoEventos>({ eventos: 0, avulsos: 0, unidades: 0 });
    let cursosDasAgendas = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const agenda of agendas) {
            const id = Number(agenda.cursoid ?? 0);
            const permitido = semDesignacao || cursosPermitidos === null || cursosPermitidos.includes(id);
            if (id > 0 && permitido && !mapa.has(id)) mapa.set(id, agenda.cursonome || `#${id}`);
        }
        return [...mapa].map(([id, nome]) => ({ id, nome }));
    });
    let agendasFiltradas = $derived(
        cursoFiltro === 0 ? []
            : cursoFiltro === -1 ? agendas.filter((agenda) => Number(agenda.cursoid ?? 0) <= 0)
                : agendas.filter((agenda) => Number(agenda.cursoid ?? 0) === cursoFiltro),
    );
    let opcoesAgendas = $derived(agendasFiltradas.map((agenda) => ({
        id: agenda.id,
        nome: agenda.cursonome ? `${agenda.title || agenda.name} — ${agenda.cursonome}` : (agenda.title || agenda.name),
    })));

    function filtrarAgendas(valor: number): void {
        cursoFiltro = valor;
        const permitidas = new Set(agendas
            .filter((agenda) => valor === -1 ? Number(agenda.cursoid ?? 0) <= 0 : Number(agenda.cursoid ?? 0) === valor)
            .map((agenda) => agenda.id));
        agendaids = valor === 0 ? [] : agendaids.filter((id) => permitidas.has(id));
    }

    // Fatos observados: as legendas da modalidade "Fatos observados" ("SIGLA — Título").
    let opcoesFato = $derived<Opcao[]>(legendas
        .filter((legenda) => legenda.categoriatipo === 'fatoobservado')
        .map((legenda) => ({ id: legenda.id, nome: legenda.sigla ? `${legenda.sigla} — ${legenda.title}` : legenda.title })));
    let metodologiasDisponiveis = $state<Opcao[]>([]);

    let diaMatriz = $state(hojeInputData());
    let selecionados = $state<ListaPresencaEventoMoodle[]>([]);
    let chaveSelecao = $derived(selecionados.map((evento) => evento.id).join(','));
    // O curso do Moodle é o comum aos eventos escolhidos.
    let cursoDerivado = $derived.by(() => {
        if (selecionados.length === 0) return 0;
        const comuns = selecionados.map((evento) => evento.courseids)
            .reduce((acc, atuais) => acc.filter((id) => atuais.includes(id)));
        return comuns[0] ?? 0;
    });

    let carregando = $state(true);
    let carregandoDados = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let erroDados = $state('');
    let confirmar = $state(false);
    let diarioAberto = $state(false);
    let dialogoDiario = $state<HTMLDialogElement | null>(null);

    // Discentes presentes e o plano gravado de cada um.
    let discentes = $state<Estudante[]>([]);
    let comListaPresenca = $state(false);
    let ausentesLista = $state(0);
    let presentesLista = $state(0);
    let registros = $state<Record<number, RegistroPlano>>({});
    let observacoes = $state<Record<number, string>>({});
    let fatosPorEstudante = $state<Record<number, number[]>>({});
    let selecaoPorEstudante = $state<Record<number, SelecaoDiscenteDiario>>({});

    // Cronograma de aprendizagem da turma nos eventos e a situação de cada discente.
    let linhasPlano = $state<LinhaPlano[]>([]);
    let situacoesPlano = $state<Record<number, SituacaoDiscentePlano>>({});
    let carregandoSituacoes = $state(false);
    // Catálogos: ementas das unidades dos eventos e os conteúdos delas.
    let ementasDisponiveis = $state<Opcao[]>([]);
    let todosConteudos = $state<(Opcao & { ementaids?: number[] })[]>([]);

    // Cada carga descarta a resposta de uma seleção anterior.
    let geracaoDados = 0;
    let geracaoCatalogo = 0;
    let geracaoSituacoes = 0;
    // A inicialização dos campos espera os dados e o plano da mesma seleção.
    let dadosDaChave = $state('');
    let planoDaChave = $state('');
    let inicializadoDaChave = '';

    /**
     * Um diário de aprendizagem por evento: o evento com diário de outra pessoa não
     * entra (quem registrou pode regravar o seu; a gestão, qualquer um). O servidor reforça.
     */
    function diarioDeOutro(evento: ListaPresencaEventoMoodle): boolean {
        if (config.podeGerir === true) return false;
        const eu = Number((config as unknown as { userid?: number }).userid ?? 0);
        return (evento.diarioautores ?? []).some((autor) => Number(autor) !== eu);
    }

    function podeSelecionarEvento(evento: ListaPresencaEventoMoodle): boolean {
        if (diarioDeOutro(evento)) return false;
        return unidadesLiberadas(evento).length > 0 && (evento.listas ?? 0) > 0
            && evento.planejado === true && mesmoEncontro(evento);
    }

    /**
     * Por que o evento não está no cronograma de aprendizagem, para a tela.
     *
     * `planomotivo` vem de `listas_presenca::eventos_do_mes()`: 'unidade' quando
     * nenhuma linha do plano cita a unidade didática do evento, 'evento' quando a
     * unidade tem plano e nenhum tópico dele trabalha este evento.
     */
    function motivoSemPlano(evento: ListaPresencaEventoMoodle): string {
        const unidades = (evento.unidades ?? []).join(', ');
        const onde = unidades === '' ? 'A unidade didática do evento' : `A unidade didática do evento (${unidades})`;
        return evento.planomotivo === 'evento'
            ? `${onde} tem cronograma de aprendizagem, mas nenhum tópico do plano trabalha este evento.`
            : `${onde} ainda não tem cronograma de aprendizagem montado.`;
    }

    /**
     * Unidade do atalho do plano: a designada para o docente no evento (a mesma
     * que o formulário oferece); sem designada, a primeira unidade do evento.
     */
    function unidadeDoPlano(evento: ListaPresencaEventoMoodle): number {
        return unidadesLiberadas(evento)[0] ?? evento.unidadeids[0] ?? 0;
    }

    function alternarEvento(evento: ListaPresencaEventoMoodle): void {
        erro = '';
        if (selecionados.some((item) => item.id === evento.id)) {
            selecionados = selecionados.filter((item) => item.id !== evento.id);
            return;
        }
        if (semDesignacao && unidadesLiberadas(evento).length === 0) {
            erro = 'Você não tem o papel de docente no curso do Moodle de nenhuma unidade didática deste evento.';
            return;
        }
        if (!semDesignacao && evento.unidadesdocente.length === 0) {
            erro = evento.bloqueiodocencia === 'designacao'
                ? (ehDocente
                    ? 'Você não tem designação vigente em nenhuma unidade didática deste evento: marque “Sem designação vigente” para selecioná-lo.'
                    : 'Você não tem designação vigente em nenhuma unidade didática deste evento.')
                : 'Este evento não tem unidade didática com designação sua em vigor e papel de docente no curso do Moodle.';
            return;
        }
        if ((evento.listas ?? 0) === 0) {
            erro = 'Este evento ainda não tem lista de presença: o diário de aprendizagem só abre com a lista.';
            return;
        }
        if (!evento.planejado) {
            erro = `${motivoSemPlano(evento)} Monte o plano em Cronograma de aprendizagem, pelo atalho do card do evento.`;
            return;
        }
        if (!mesmoEncontro(evento)) {
            erro = 'Os eventos precisam ser do mesmo dia, ter o mesmo início e término e a mesma unidade didática.';
            return;
        }
        selecionados = [...selecionados, evento].sort((a, b) => a.data - b.data || a.starttime.localeCompare(b.starttime));
    }

    function unidadesComuns(lista: ListaPresencaEventoMoodle[]): number[] {
        if (lista.length === 0) return [];
        return lista.slice(1).reduce(
            (comuns, evento) => comuns.filter((id) => (evento.unidadeids ?? []).includes(id)),
            [...(lista[0].unidadeids ?? [])],
        );
    }

    /** Mesmo encontro: mesmo dia, início e término e unidade didática em comum. */
    function mesmoEncontro(evento: ListaPresencaEventoMoodle): boolean {
        if (selecionados.length === 0) return true;
        const referencia = selecionados[0];
        return (evento.datacalendario ?? String(evento.data)) === (referencia.datacalendario ?? String(referencia.data))
            && evento.starttime === referencia.starttime
            && evento.endtime === referencia.endtime
            && unidadesComuns([...selecionados, evento]).length > 0;
    }

    /** Discentes presentes e o plano gravado (`diario_dados`). */
    async function carregarDados(chave: string, cursoid: number, eventos: number[]): Promise<void> {
        const minha = ++geracaoDados;
        erroDados = '';
        if (eventos.length === 0 || !cursoid) {
            discentes = [];
            registros = {};
            comListaPresenca = false;
            dadosDaChave = chave;
            return;
        }
        carregandoDados = true;
        const r = await operationApi<{
            estudantes: Estudante[]; registros: Record<number, RegistroPlano>; comlista: boolean; ausentes: number;
            presentes?: number;
        }>(config.apiUrl, config.sesskey, 'diario_dados', { cursoid, eventos, semdesignacao: semDesignacao });
        if (minha !== geracaoDados) return;
        carregandoDados = false;
        if (!r.ok) {
            erroDados = r.error;
            discentes = [];
            registros = {};
            comListaPresenca = false;
            dadosDaChave = chave;
            return;
        }
        discentes = r.estudantes;
        registros = r.registros ?? {};
        comListaPresenca = r.comlista;
        ausentesLista = Number(r.ausentes ?? 0);
        presentesLista = Number(r.presentes ?? 0);
        // Os campos de cada discente são ligados pelas props (`bind`) assim que a
        // lista aparece, mas `inicializarCampos()` só roda depois que o cronograma de aprendizagem da
        // turma chega (`diario_plano`, disparado pelo `PlanoEventosDiario`). Até lá a
        // chave não existe e o `$bindable([])` do `MultiSelect` devolve o default
        // ao pai — uma escrita no `$state` deste componente durante a renderização
        // do filho. Com a chave criada aqui, o filho só lê. O plano preenche os
        // valores depois (o que o usuário já editou é preservado).
        const observacoesAtuais = { ...observacoes };
        const fatosAtuais = { ...fatosPorEstudante };
        for (const discente of discentes) {
            observacoesAtuais[discente.id] ??= '';
            fatosAtuais[discente.id] ??= [];
        }
        observacoes = observacoesAtuais;
        fatosPorEstudante = fatosAtuais;
        dadosDaChave = chave;
    }

    /** Ementas das unidades dos eventos e todos os conteúdos delas (filtro por discente). */
    async function carregarCatalogo(eventos: number[]): Promise<void> {
        const minha = ++geracaoCatalogo;
        if (eventos.length === 0) {
            ementasDisponiveis = [];
            todosConteudos = [];
            return;
        }
        const r = await operationApi<{ ementas: Opcao[] }>(config.apiUrl, config.sesskey, 'diario_ementas',
            { eventos, semdesignacao: semDesignacao });
        if (minha !== geracaoCatalogo) return;
        ementasDisponiveis = r.ok ? r.ementas : [];
        const ids = ementasDisponiveis.map((ementa) => ementa.id);
        if (ids.length === 0) {
            todosConteudos = [];
            return;
        }
        const c = await operationApi<{ conteudos: (Opcao & { ementaids?: number[] })[] }>(
            config.apiUrl, config.sesskey, 'diario_conteudos', { eventos, ementaids: ids, semdesignacao: semDesignacao });
        if (minha !== geracaoCatalogo) return;
        todosConteudos = c.ok ? c.conteudos : [];
    }

    async function carregarSituacoesPlano(): Promise<void> {
        const minha = ++geracaoSituacoes;
        const linhas = linhasPlano;
        const alunos = discentes.map((discente) => discente.id);
        // Ementas e conteúdos das unidades dos eventos (o catálogo do diário): a
        // situação deles é editável no diário mesmo fora das linhas do plano.
        const ementasCatalogo = ementasDisponiveis.map((item) => item.id);
        const conteudosCatalogo = todosConteudos.map((item) => item.id);
        if (alunos.length === 0 || (linhas.length === 0 && ementasCatalogo.length === 0)) {
            situacoesPlano = {};
            carregandoSituacoes = false;
            return;
        }
        const unicos = (ids: number[]): number[] => [...new Set(ids)];
        carregandoSituacoes = true;
        const r = await operationApi<{ situacoes: Record<number, SituacaoDiscentePlano> }>(
            config.apiUrl, config.sesskey, 'diario_plano_situacoes', {
                cursoid: cursoDerivado,
                alunos,
                cursoids: unicos(linhas.map((linha) => linha.cursoid)),
                unidadeids: unicos(linhas.map((linha) => linha.unidadeid)),
                ementaids: unicos([...linhas.flatMap((linha) => linha.ementas.map((item) => item.id)), ...ementasCatalogo]),
                conteudoids: unicos([...linhas.flatMap((linha) => linha.conteudos.map((item) => item.id)), ...conteudosCatalogo]),
            });
        if (minha !== geracaoSituacoes) return;
        carregandoSituacoes = false;
        situacoesPlano = r.ok ? r.situacoes : {};
    }

    /** O cronograma de aprendizagem da turma nos eventos chegou (`PlanoEventosDiario`). */
    function aoPlano(linhas: LinhaPlano[]): void {
        linhasPlano = linhas;
        planoDaChave = untrack(() => chaveSelecao);
    }

    /**
     * Campos de cada discente: o plano gravado no evento ou, sem ele, o cronograma de aprendizagem da
     * turma (a união das linhas do plano dos eventos). Uma vez por seleção, para
     * não desfazer o que o usuário já editou.
     */
    function inicializarCampos(): void {
        const unir = (campo: 'ementas' | 'conteudos' | 'metodologias'): number[] =>
            [...new Set(linhasPlano.flatMap((linha) => linha[campo].map((item) => item.id)))];
        const padrao = { metodologiaids: unir('metodologias'), ementaids: unir('ementas'), conteudoids: unir('conteudos') };
        const obs: Record<number, string> = {};
        const fatos: Record<number, number[]> = {};
        const selecao: Record<number, SelecaoDiscenteDiario> = {};
        for (const discente of discentes) {
            const gravado = registros[discente.id];
            obs[discente.id] = gravado?.observacao ?? '';
            fatos[discente.id] = [...(gravado?.fatolegendaids ?? [])];
            const base = gravado ?? padrao;
            selecao[discente.id] = {
                metodologiaids: [...base.metodologiaids],
                ementaids: [...base.ementaids],
                conteudoids: [...base.conteudoids],
            };
        }
        observacoes = obs;
        fatosPorEstudante = fatos;
        selecaoPorEstudante = selecao;
    }

    $effect(() => {
        // A seleção muda: relê presentes, plano gravado e catálogos.
        const chave = chaveSelecao;
        const cursoid = cursoDerivado;
        untrack(() => {
            const eventos = selecionados.map((evento) => evento.id);
            linhasPlano = [];
            planoDaChave = eventos.length === 0 ? chave : '';
            void carregarDados(chave, cursoid, eventos);
            void carregarCatalogo(eventos);
        });
    });

    $effect(() => {
        // Dados e plano da mesma seleção: inicializa os campos (uma vez) e lê as situações.
        const chave = chaveSelecao;
        // O catálogo de ementas e conteúdos chega à parte: relê as situações com ele.
        void todosConteudos;
        void ementasDisponiveis;
        if (dadosDaChave !== chave || planoDaChave !== chave) return;
        untrack(() => {
            if (inicializadoDaChave !== chave) {
                inicializadoDaChave = chave;
                inicializarCampos();
            }
            void carregarSituacoesPlano();
        });
    });

    $effect(() => {
        // Tirar uma agenda da escolha tira os eventos dela.
        const escolhidas = new Set(agendaids);
        const atuais = untrack(() => selecionados);
        const mantidos = atuais.filter((evento) => escolhidas.has(Number(evento.agendaid ?? 0)));
        if (mantidos.length !== atuais.length) selecionados = mantidos;
    });

    $effect(() => {
        if (!dialogoDiario) return;
        if (diarioAberto && !dialogoDiario.open) {
            dialogoDiario.showModal();
            aoModal(true);
        } else if (!diarioAberto && dialogoDiario.open) {
            dialogoDiario.close();
            aoModal(false);
        }
    });

    // O diário só abre com lista de presença **e** cronograma de aprendizagem em todos os
    // eventos escolhidos: sem a lista não há quem marcar como presente, e sem o plano
    // não há metodologias, ementas e conteúdos de referência para o plano dos discentes.
    const podeAbrirDiario = $derived(selecionados.length > 0
        && selecionados.every((evento) => (evento.listas ?? 0) > 0 && evento.planejado));

    function abrirDiario(): void {
        erro = '';
        if (selecionados.length === 0) {
            erro = 'Selecione ao menos um evento na matriz agenda × evento.';
            return;
        }
        if (!podeAbrirDiario) {
            const semlista = selecionados.some((evento) => (evento.listas ?? 0) === 0);
            const semplano = selecionados.some((evento) => !evento.planejado);
            erro = semlista && semplano
                ? 'Todos os eventos escolhidos precisam ter lista de presença e cronograma de aprendizagem.'
                : (semlista
                    ? 'Todos os eventos escolhidos precisam ter lista de presença.'
                    : 'Todos os eventos escolhidos precisam ter cronograma de aprendizagem.');
            return;
        }
        diarioAberto = true;
    }

    function fecharDiario(): void {
        diarioAberto = false;
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!comListaPresenca) {
            erro = 'Os eventos escolhidos ainda não têm lista de presença.';
            return;
        }
        if (discentes.length === 0) {
            erro = 'A lista de presença dos eventos escolhidos não tem discentes do curso.';
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ total: number }>(config.apiUrl, config.sesskey, 'diario_salvar', {
            cursoid: cursoDerivado,
            eventos: selecionados.map((evento) => evento.id),
            // Opção "Sem designação vigente": o servidor grava a opção e o nome do docente.
            semdesignacao: semDesignacao,
            alunos: discentes.map((discente) => ({
                userid: discente.id,
                observacao: (observacoes[discente.id] ?? '').trim(),
                fatolegendaids: fatosPorEstudante[discente.id] ?? [],
                ...(selecaoPorEstudante[discente.id] ?? { metodologiaids: [], ementaids: [], conteudoids: [] }),
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        diarioAberto = false;
        versaoMatriz++;
        aoSalvo(`Cronograma de aprendizagem de ${r.total} discente(s) gravado.`);
        // O Cronograma de aprendizagem aberto em outra aba relê na hora.
        avisarPlanoAlterado();
        // Relê o gravado: reabrir os eventos mostra o que foi salvo.
        const chave = chaveSelecao;
        inicializadoDaChave = '';
        dadosDaChave = '';
        void carregarDados(chave, cursoDerivado, selecionados.map((evento) => evento.id));
        // A situação acadêmica foi recalculada pelo servidor ao gravar.
        void carregarSituacoesPlano();
    }

    /*
     * Selo "N no plano" reativo: a matriz relê os eventos da semana (a contagem de
     * discentes com plano gravado vem de `lista_presenca_eventos`) quando este
     * formulário grava, quando outra aba avisa (`ouvirPlanoAlterado`, também a
     * exclusão na lista de cadastrados) e a cada 30s com a aba visível — o que
     * cobre o diário gravado por outra pessoa. A releitura é silenciosa.
     */
    let versaoMatriz = $state(0);
    const INTERVALO_MATRIZ_MS = 30000;

    function atualizarMatriz(): void {
        if (document.visibilityState === 'visible') versaoMatriz++;
    }

    $effect(() => {
        const pararDeOuvir = ouvirPlanoAlterado(() => versaoMatriz++);
        const relogio = setInterval(atualizarMatriz, INTERVALO_MATRIZ_MS);
        document.addEventListener('visibilitychange', atualizarMatriz);
        return () => {
            pararDeOuvir();
            clearInterval(relogio);
            document.removeEventListener('visibilitychange', atualizarMatriz);
        };
    });

    function limpar(): void {
        diarioAberto = false;
        selecionados = [];
    }

    onMount(async () => {
        const [legendasR, progR, metR, cursosR] = await Promise.all([
            operationApi<{ registros: RegistroLegenda[]; categorias?: { id: number; tipo: string }[] }>(
                config.apiUrl, config.sesskey, 'legenda_listar', { uso: 'diario' }),
            operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[] }>(
                config.apiUrl, config.sesskey, 'programacao_listar'),
            operationApi<{ metodologias: Opcao[] }>(config.apiUrl, config.sesskey, 'diario_metodologias'),
            operationApi<{ cursos: { id: number }[]; docente?: boolean; docentenome?: string }>(
                config.apiUrl, config.sesskey, 'diario_cursos'),
        ]);
        carregando = false;
        if (cursosR.ok) {
            cursosPermitidos = cursosR.cursos.map((curso) => Number(curso.id));
            ehDocente = cursosR.docente === true;
            nomeDocente = cursosR.docentenome ?? '';
        }
        if (legendasR.ok) {
            legendas = legendasR.registros;
            categorias = legendasR.categorias ?? [];
        }
        if (progR.ok) {
            agendas = progR.agendas;
            modalidades = progR.modalidades ?? [];
        } else {
            erro = progR.error;
        }
        if (metR.ok) metodologiasDisponiveis = metR.metodologias;
        if (eventoInicial) {
            const pedido = eventoInicial;
            aoEventoInicial();
            await aplicarEventoInicial(pedido);
        }
    });

    /** Link direto: abre a agenda e o dia do evento e o seleciona (mesmas regras do card). */
    async function aplicarEventoInicial(pedido: { eventoid: number; agendaid: number; data: string }): Promise<void> {
        const agenda = agendas.find((item) => Number(item.id) === Number(pedido.agendaid));
        if (!agenda) {
            erro = 'A agenda do evento escolhido não está disponível para o seu perfil.';
            return;
        }
        const cursoDaAgenda = Number(agenda.cursoid ?? 0);
        cursoFiltro = cursoDaAgenda > 0 ? cursoDaAgenda : -1;
        agendaids = [Number(agenda.id)];
        diaMatriz = pedido.data;
        const inicio = chaveDoDia(pedido.data);
        const r = await operationApi<{ eventos: ListaPresencaEventoMoodle[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_eventos', {
                agendaids: [Number(agenda.id)], inicio, fim: inicio + 86399,
                inicioData: pedido.data, fimData: pedido.data, diario: true,
            });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const evento = r.eventos.find((item) => Number(item.id) === Number(pedido.eventoid));
        if (!evento) {
            erro = 'O evento escolhido não foi encontrado na programação da agenda.';
            return;
        }
        alternarEvento(evento);
    }
</script>

<div class="gs-acesso">
    <PainelServico idTitulo="gs-acesso-titulo">
    {#snippet icone()}<BookOutline />{/snippet}
    {#snippet titulo()}Diário de aprendizagem{/snippet}

    {#if erro && !diarioAberto}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        {#if !categoriaFatoExiste}
            <Alerta tom="aviso" papel="status">
                A modalidade de legenda <strong>Fatos observados</strong> não existe: os fatos observados ficam
                sem opções até ela ser cadastrada em <strong>Modalidade de legenda</strong>.
            </Alerta>
        {/if}
        <form class="gs-acesso-form gs-prog-form" aria-labelledby="gs-acesso-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Eventos da programação
                </legend>
                <!-- A mesma barra da Programação: curso, agendas e os indicadores da semana. -->
                <BarraProgramacao id="gs-di" {cursoFiltro} cursos={cursosDasAgendas} aoCurso={filtrarAgendas}
                    {opcoesAgendas} bind:agendaids rotuloAgendas="Agendas da programação" resumo={resumoSemana}>
                    {#if cursosDasAgendas.length === 0 && cursosPermitidos !== null}
                        <p class="sys-vazio">
                            {#if config.podeGerir === true}
                                Nenhum curso acadêmico cadastrado tem agenda na programação.
                            {:else}
                                Nenhum curso acadêmico tem designação vigente sua em alguma unidade didática: o
                                diário de aprendizagem só lista esses cursos.
                            {/if}
                        </p>
                    {/if}
                </BarraProgramacao>

                {#if ehDocente}
                    <!-- Só para quem é docente: libera os eventos pelo papel de docente no
                         curso do Moodle da unidade, sem a designação vigente. -->
                    <label class="gs-di-semdesignacao">
                        <input type="checkbox" checked={semDesignacao}
                            onchange={(e) => alternarSemDesignacao(e.currentTarget.checked)} />
                        <span>
                            <strong>Sem designação vigente</strong>
                            <span class="sys-muted">
                                Selecionar eventos das unidades didáticas em que você é docente no curso do Moodle,
                                sem designação em vigor. O diário registra a opção e o seu nome{nomeDocente ? ` (${nomeDocente})` : ''}.
                            </span>
                        </span>
                    </label>
                {/if}

            {#if cursoFiltro !== 0 && agendaids.length > 0}
                <!-- Matriz agenda × evento (a mesma da Programação e da lista de presença):
                     só seleciona eventos com lista de presença e designação em vigor. -->
                <MatrizSelecaoEventos {config} id="gs-di-matriz" {agendaids} {agendas} {modalidades}
                    diario mostrarSelecionados={false} bind:dia={diaMatriz} {selecionados} versao={versaoMatriz}
                    bind:resumo={resumoSemana}
                    podeSelecionar={podeSelecionarEvento}
                    aoAlternar={alternarEvento} aoErro={(mensagem) => (erro = mensagem)}>
                    {#snippet selos(evento, marcado)}
                        {#if !marcado && diarioDeOutro(evento)}
                            <Selo tom="aviso" tamanho="sm" titulo="Só é permitido um diário de aprendizagem por evento">
                                Já tem diário de aprendizagem
                            </Selo>
                        {/if}
                        {#if (evento.diarios ?? 0) > 0}
                            <Selo tom="neutro" tamanho="sm" titulo="Discentes com cronograma de aprendizagem gravado neste evento">
                                {evento.diarios} no plano
                            </Selo>
                        {/if}
                        {#if !marcado && semDesignacao && unidadesLiberadas(evento).length === 0}
                            <Selo tom="aviso" tamanho="sm"
                                titulo="Sem papel de docente no curso do Moodle da unidade didática do evento">
                                Sem papel de docente
                            </Selo>
                        {:else if !marcado && semDesignacao && evento.unidadesdocente.length === 0}
                            <Selo tom="info" tamanho="sm"
                                titulo="Selecionável pela opção Sem designação vigente (papel de docente no curso do Moodle)">
                                Sem designação vigente
                            </Selo>
                        {:else if !marcado && !semDesignacao && evento.unidadesdocente.length === 0 && evento.bloqueiodocencia === 'designacao'}
                            <Selo tom="aviso" tamanho="sm" titulo="Sem designação vigente na unidade didática do evento">
                                Sem designação vigente
                            </Selo>
                        {:else if !marcado && !semDesignacao && evento.unidadesdocente.length === 0}
                            <Selo tom="aviso" tamanho="sm"
                                titulo="Com designação vigente, mas sem papel de docente no curso do Moodle da unidade didática do evento">
                                Sem papel de docente
                            </Selo>
                        {/if}
                        <!-- Lista e plano são exigências independentes da designação:
                             aparecem sempre que faltam, junto do selo da designação, para
                             quem não pode selecionar ver tudo o que falta de uma vez. -->
                        {#if !marcado && (evento.listas ?? 0) === 0}
                            <Selo tom="aviso" tamanho="sm" titulo="O evento ainda não tem lista de presença">
                                Sem lista de presença
                            </Selo>
                        {/if}
                        {#if !marcado && !evento.planejado}
                            <!-- O selo explica o motivo; o botão "Montar plano" fica abaixo
                                 do card (snippet avisoEvento), como na Programação. -->
                            <Selo tom="aviso" tamanho="sm" titulo={evento.planomotivo === 'evento'
                                ? 'A unidade didática do evento tem cronograma de aprendizagem, mas nenhum tópico do plano trabalha este evento'
                                : 'A unidade didática do evento ainda não tem cronograma de aprendizagem montado'}>
                                {evento.planomotivo === 'evento' ? 'Evento fora do plano' : 'Sem cronograma de aprendizagem'}
                            </Selo>
                        {/if}
                        <!-- Não forma o mesmo encontro dos já escolhidos (dia, horário
                             ou unidade didática diferente): sempre visível, como na lista
                             de presença, junto dos demais motivos. -->
                        {#if !marcado && !mesmoEncontro(evento)}
                            <Selo tom="aviso" tamanho="sm" titulo="Outro dia, horário ou unidade didática dos eventos já escolhidos">
                                Outro encontro
                            </Selo>
                        {/if}
                    {/snippet}
                    {#snippet avisoEvento(evento)}
                        {#if !evento.planejado && !selecionados.some((item) => item.id === evento.id)}
                            <!-- O botão compacto da Programação: abre o Cronograma de aprendizagem na
                                 unidade do evento, com o evento já marcado na Edição. -->
                            <AvisoSemPlano compacto unidadeid={unidadeDoPlano(evento)}
                                motivo={evento.planomotivo} eventoids={[evento.id]} />
                        {/if}
                    {/snippet}

                    <div class="gs-di-abrir">
                        <button type="button" class="sys-botao sys-botao-primario"
                            onclick={abrirDiario} disabled={!podeAbrirDiario}>
                            Abrir diário de aprendizagem
                        </button>
                        {#if selecionados.length > 0 && !podeAbrirDiario}
                            <p class="sys-muted" role="status">
                                O diário só abre com <strong>lista de presença</strong> e
                                <strong>cronograma de aprendizagem</strong> em todos os eventos selecionados.
                            </p>
                        {/if}
                    </div>
                </MatrizSelecaoEventos>
            {/if}
            </fieldset>

            <dialog bind:this={dialogoDiario} class="sys-caixa-dialogo gs-modal-diario"
                aria-labelledby="gs-di-dialogo-titulo"
                oncancel={(evento) => { evento.preventDefault(); fecharDiario(); }}>
                <div class="sys-painel-cabecalho">
                    <div class="sys-faixa-escura">
                        <h2 id="gs-di-dialogo-titulo">Diário de aprendizagem</h2>
                    </div>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDiario}>Fechar</button>
                </div>
                <div class="sys-cartao-corpo sys-dialogo-corpo">
                    {#if erro}
                        <Alerta tom="erro" papel="alert">{erro}</Alerta>
                    {/if}
                    {#if semDesignacao}
                        <Alerta tom="aviso" papel="status">
                            Diário pela opção <strong>Sem designação vigente</strong>: o registro grava a opção e o
                            docente {nomeDocente || 'que salvar'}.
                        </Alerta>
                    {/if}
                    <fieldset class="gs-selecionados gs-acesso-bloco">
                        <legend>Eventos selecionados</legend>
                        {#if selecionados.length === 0}
                            <p class="sys-vazio">Nenhum evento selecionado.</p>
                        {:else}
                            <ul class="gs-eventos-lista">
                                {#each selecionados as evento (evento.id)}
                                    <li class="gs-evento-item">
                                        <span class="gs-evento-info">
                                            <strong>{evento.name}</strong>
                                            <span class="sys-muted">
                                                {dataDoCalendario(evento.datacalendario, evento.data)} · {evento.starttime}–{evento.endtime}
                                                {evento.agendanome ? ` · ${evento.agendanome}` : ''}
                                            </span>
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </fieldset>

                    {#if selecionados.length > 0}
                        <!-- O cronograma de aprendizagem da turma nos eventos: referência e padrão de quem ainda
                             não tem plano gravado. -->
                        <PlanoEventosDiario {config} eventos={selecionados} aoCarregar={aoPlano} />
                    {/if}

                    <fieldset class="gs-acesso-bloco">
                        <legend class="gs-acesso-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">2</span> Cronograma de aprendizagem dos discentes
                        </legend>
                        {#if carregandoDados}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando os discentes…</p>
                        {:else if erroDados}
                            <Alerta tom="erro" papel="alert">{erroDados}</Alerta>
                        {:else if !comListaPresenca}
                            <Alerta tom="aviso" papel="status">
                                Os eventos escolhidos ainda não têm lista de presença: o diário só abre com a lista.
                            </Alerta>
                        {:else if discentes.length === 0}
                            <p class="sys-vazio">A lista de presença dos eventos escolhidos não tem discentes do curso.</p>
                        {:else}
                            <Alerta tom="info" papel="status">
                                Todos os {discentes.length} discente(s) da lista de presença dos eventos recebem o plano de
                                aprendizagem: {presentesLista} presente(s) e {ausentesLista} ausente(s).
                                Os ausentes aparecem destacados, com o motivo da ausência. Os campos de quem ainda não tem plano gravado vêm do cronograma de aprendizagem da turma.
                            </Alerta>
                            <div class="gs-diario-cabecalho" aria-hidden="true">
                                <span>Discente</span>
                                <span>Observações</span>
                                <span>Fatos observados</span>
                            </div>
                            <ul class="gs-discentes-lista">
                                {#each discentes as discente (discente.id)}
                                    <li class="gs-discente gs-discente-diario" class:gs-discente-ausente={discente.presenca === 'A'}>
                                        <span class="gs-discente-nome">
                                            <strong>{discente.nome}</strong>
                                            <span class="sys-muted">{discente.email}</span>
                                            {#if discente.presenca === 'P'}
                                                <Selo tom="sucesso" tamanho="sm">Presente</Selo>
                                            {:else if discente.presenca === 'A'}
                                                <Selo tom="erro" tamanho="sm">Ausente{discente.motivo ? ` · ${discente.motivo}` : ''}</Selo>
                                            {/if}
                                            {#if registros[discente.id]}
                                                <Selo tom="sucesso" tamanho="sm">Plano gravado</Selo>
                                            {/if}
                                        </span>
                                        <div class="gs-diario-campo">
                                            <label class="sr-only" for={`gs-di-obs-${discente.id}`}>Observações de {discente.nome}</label>
                                            <textarea id={`gs-di-obs-${discente.id}`} class="sys-area-texto" rows="2"
                                                placeholder="Observações" bind:value={observacoes[discente.id]}></textarea>
                                        </div>
                                        <div class="gs-diario-campo">
                                            <MultiSelect rotulo={`Fatos observados de ${discente.nome}`} opcoes={opcoesFato}
                                                bind:selecionados={fatosPorEstudante[discente.id]}
                                                textoVazio="Nenhuma legenda na modalidade Fatos observados." />
                                        </div>
                                        {#if selecaoPorEstudante[discente.id]}
                                            <PlanoDiscenteDiario nome={discente.nome}
                                                bind:selecao={selecaoPorEstudante[discente.id]}
                                                ementasOpcoes={ementasDisponiveis}
                                                conteudosOpcoes={todosConteudos}
                                                metodologiasOpcoes={metodologiasDisponiveis}
                                                linhas={linhasPlano} eventos={selecionados}
                                                situacao={situacoesPlano[discente.id]}
                                                carregando={carregandoSituacoes} />
                                        {/if}
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </fieldset>
                    {#if aoDetalharMetodologia && metodologiasDisponiveis.length > 0}
                        <!-- Detalhe de qualquer metodologia (drawer da direita, só leitura). -->
                        <details class="gs-diario-metodologias-detalhe">
                            <summary>Consultar metodologias didáticas</summary>
                            <ul class="gs-diario-metodologias" aria-label="Metodologias didáticas">
                                {#each metodologiasDisponiveis as metodologia (metodologia.id)}
                                    <li>
                                        <span>{metodologia.nome}</span>
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                            onclick={(e) => aoDetalharMetodologia?.({ id: metodologia.id, title: metodologia.nome },
                                                e.currentTarget as HTMLElement)}>
                                            Detalhes<span class="sr-only"> {metodologia.nome}</span>
                                        </button>
                                    </li>
                                {/each}
                            </ul>
                        </details>
                    {/if}
                    <div class="sys-dialogo-rodape">
                        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                        <button type="submit" class="sys-botao sys-botao-primario"
                            disabled={salvando || discentes.length === 0 || !comListaPresenca} aria-busy={salvando}>
                            Salvar cronograma de aprendizagem
                        </button>
                    </div>
                    {#if detalhe}
                        {@render detalhe()}
                    {/if}
                </div>
            </dialog>
        </form>
    {/if}
    </PainelServico>
</div>

<DialogoConfirmacao aberto={confirmar}
    titulo="Salvar cronograma de aprendizagem"
    mensagem={`Gravar o cronograma de aprendizagem de ${discentes.length} discente(s) — ${presentesLista} presente(s) e ${ausentesLista} ausente(s) — em ${selecionados.length} evento(s)${semDesignacao ? ` pela opção "Sem designação vigente" (docente: ${nomeDocente})` : ''}? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)} />

<style>
    /* Discente ausente (ou sem marcação): a linha continua editável, com a borda de
       aviso para o docente perceber que ele não estava na aula. */
    .gs-discente-ausente {
        border-left: 3px solid var(--color-error);
        background: color-mix(in srgb, var(--color-error) 5%, transparent);
    }
    .gs-di-semdesignacao {
        display: flex;
        align-items: flex-start;
        gap: 0.5rem;
        margin: 0.5rem 0;
        font-size: 0.88rem;
        cursor: pointer;
    }
    .gs-di-semdesignacao > span {
        display: grid;
        gap: 0.1rem;
    }
    .gs-di-semdesignacao input {
        margin-top: 0.2rem;
    }
    .gs-di-abrir {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.45rem 0.75rem;
    }
    .gs-di-abrir p {
        margin: 0;
        font-size: 0.82rem;
        text-align: end;
    }
    .gs-diario-cabecalho,
    .gs-discente-diario {
        display: grid;
        grid-template-columns: minmax(10rem, 15rem) minmax(12rem, 1fr) minmax(12rem, 17rem);
        gap: 0.75rem;
        align-items: start;
    }
    .gs-diario-cabecalho {
        padding: 0 0.6rem;
        font-size: 0.8rem;
        font-weight: 650;
    }
    .gs-discente-diario {
        justify-content: normal;
    }
    .gs-discente-diario .gs-discente-nome {
        display: grid;
        gap: 0.15rem;
        justify-items: start;
    }
    .gs-discente-diario .gs-diario-campo {
        display: grid;
        gap: 0.25rem;
    }
    :global(.gs-discente-diario > .gs-diario-campo .gs-multi > .sys-label) {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
    }
    @media (max-width: 900px) {
        .gs-diario-cabecalho {
            display: none;
        }
        .gs-discente-diario {
            grid-template-columns: 1fr;
        }
        :global(.gs-discente-diario > .gs-diario-campo .gs-multi > .sys-label) {
            position: static;
            width: auto;
            height: auto;
            overflow: visible;
            clip-path: none;
        }
    }
    .gs-diario-metodologias {
        display: grid;
        gap: 0.35rem;
        margin: 0.4rem 0 0;
        padding: 0;
        list-style: none;
    }
    .gs-diario-metodologias li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.35rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-diario-metodologias-detalhe summary {
        cursor: pointer;
        font-weight: 650;
    }
</style>
