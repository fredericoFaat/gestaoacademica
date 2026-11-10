<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { enviarArquivo, operationApi, urlArquivo } from '../lib/api';
    import { baixarArquivo, TIPO_ICAL } from '../lib/arquivo';
    import { chaveDoDia, mesAnterior as mesAnteriorDe, inicioDoMes, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import { dataCurta, mesAno } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../lib/paginar';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { CalendarWeekOutline, ChevronDownOutline } from 'flowbite-svelte-icons';
    import type {
        Agenda,
        DetalheProgramacao,
        HorarioModalidade,
        Opcao,
        ProgramacaoEvento,
    } from '../lib/types';

    let {
        config,
        registro = null,
        aoSalvo,
    }: {
        config: ConfigApp;
        registro?: DetalheProgramacao | null;
        aoSalvo: (mensagem: string) => void;
    } = $props();

    interface EventoRascunho {
        name: string;
        starttime: string;
        endtime: string;
        unidadeids: number[];
        /** Curso acadêmico do plugin: o projeto pedagógico é herdado dele. */
        cursoid: number;
        /** Projeto pedagógico herdado do curso: a turma e as subturmas vêm dele. */
        projetoid: number;
        /** Subturmas da turma herdada que continuam valendo no evento. */
        subturmaids: number[];
        /** Docentes com designação na unidade didática, vinculados ao evento. */
        docenteids: number[];
        /** Nomes dos docentes vinculados, para a lista do dia. */
        docentes?: string[];
        /**
         * Agendas em que o evento está gravado. O rascunho é a união das agendas
         * selecionadas; o mesmo evento em mais de uma soma os ids aqui, e é o que
         * o modal do evento mostra ("Agenda(s) do evento").
         */
        agendas?: number[];
    }

    interface DiaRascunho {
        data: number;
        eventos: EventoRascunho[];
    }

    /** Sobreposição encontrada no mesmo dia, com o intervalo e as agendas envolvidas. */
    interface SobreposicaoEvento {
        data: number;
        inicio: string;
        fim: string;
        nome: string;
        agendas: string;
    }

    /** Evento lido de um arquivo iCalendar (ajax/ical.php). */
    interface IcalEvento {
        name: string;
        starttime: string;
        endtime: string;
    }

    /** Dia do arquivo iCalendar, com os eventos dele. */
    interface IcalDia {
        data: number;
        dataformatada: string;
        eventos: IcalEvento[];
    }

    /** Prévia da leitura do arquivo iCalendar. */
    interface PreviaIcal {
        arquivo: string;
        dias: IcalDia[];
        avisos: string[];
        total: number;
    }

    let agendas = $state<Agenda[]>([]);
    let modalidades = $state<HorarioModalidade[]>([]);
    let unidades = $state<Opcao[]>([]);
    // Projeto pedagógico do evento: a unidade didática é escolhida entre as
    // herdadas do currículo dele, então o projeto vem primeiro.
    let projetos = $state<{
        id: number;
        title: string;
        unidadeids: number[];
        /** Cursos do Moodle ligados aos currículos do projeto (relação antiga). */
        courseids: number[];
        cursos: { id: number; nome: string }[];
        /** Cursos acadêmicos do plugin ligados ao projeto pelo vínculo do curso. */
        cursoidsplugin: number[];
        cursosplugin: { id: number; nome: string }[];
        /** Turmas herdadas do projeto pelo vínculo do curso (só leitura). */
        turmas: string[];
        /** Subturmas das turmas herdadas, que o evento pode manter ou remover. */
        subturmas: { id: number; title: string }[];
    }[]>([]);
    let projetoEvento = $state(0);
    let cursoEvento = $state('');

    /**
     * Cursos que levam a um projeto pedagógico do usuário.
     *
     * Cada opção é o par curso + projeto: o mesmo curso em dois currículos
     * aparece uma vez por projeto, com o nome sufixado para desambiguar. O
     * projeto não é escolhido no evento — ele é herdado da opção.
     */
    let cursosDoEvento = $derived.by(() => {
        const usos = new Map<number, number>();
        for (const projeto of projetos) {
            for (const curso of projeto.cursosplugin ?? []) {
                usos.set(curso.id, (usos.get(curso.id) ?? 0) + 1);
            }
        }
        const opcoes: { chave: string; id: number; nome: string; projetoid: number }[] = [];
        for (const projeto of projetos) {
            for (const curso of projeto.cursosplugin ?? []) {
                const repetido = (usos.get(curso.id) ?? 0) > 1;
                opcoes.push({
                    chave: `${curso.id}:${projeto.id}`,
                    id: curso.id,
                    nome: repetido ? `${curso.nome} — ${projeto.title}` : curso.nome,
                    projetoid: projeto.id,
                });
            }
        }
        return opcoes;
    });

    /** Unidades herdadas do projeto escolhido (vazio enquanto não há projeto). */
    let unidadesDoProjeto = $derived.by(() => {
        if (projetoEvento <= 0) {
            return [];
        }
        const permitidas = new Set(
            projetos.find((projeto) => projeto.id === projetoEvento)?.unidadeids ?? [],
        );
        return unidades.filter((unidade) => permitidas.has(unidade.id));
    });

    /** Turmas herdadas do projeto escolhido: o evento não escolhe a turma. */
    let turmasDoProjeto = $derived(
        projetos.find((projeto) => projeto.id === projetoEvento)?.turmas ?? [],
    );

    /** Subturmas das turmas herdadas: o evento decide quais continuam valendo. */
    let subturmasDoProjeto = $derived(
        projetos.find((projeto) => projeto.id === projetoEvento)?.subturmas ?? [],
    );

    // Nomes para a lista dos eventos do dia: o rascunho guarda ids, e o nome vem
    // do cadastro do projeto/subturma que a tela já carregou.
    let nomesProjetos = $derived(new Map(projetos.map((projeto) => [projeto.id, projeto.title])));
    let nomesSubturmas = $derived(new Map(projetos.flatMap((projeto) =>
        projeto.subturmas.map((subturma) => [subturma.id, subturma.title] as [number, string]))));

    /**
     * Nome da agenda pela lista carregada.
     *
     * O evento guarda os ids das agendas de origem: o modal e a lista do dia
     * mostram o Título da agenda, nunca o id.
     */
    function nomeAgenda(agendaid: number): string {
        const agenda = agendas.find((item) => item.id === agendaid);
        return agenda ? (agenda.title || agenda.name) : `#${agendaid}`;
    }

    /**
     * Agendas de um choque, no formato "A × B" quando são diferentes.
     *
     * O rascunho reúne as agendas selecionadas; o mesmo evento em mais de uma
     * agenda aparece uma vez só, com todos os ids em `agendas`.
     */
    function rotuloAgendasConflito(minhas: number[], outras: number[]): string {
        const rotulos = new Set<string>();
        for (const minha of minhas) {
            for (const outra of outras) {
                rotulos.add(minha === outra
                    ? nomeAgenda(minha)
                    : `${nomeAgenda(minha)} × ${nomeAgenda(outra)}`);
            }
        }
        return rotulos.size > 0 ? [...rotulos].join(' · ') : 'Agendas selecionadas';
    }

    /**
     * Eventos do mesmo dia que se sobrepõem ao intervalo informado.
     *
     * A comparação é de intervalos abertos: terminar exatamente quando o outro
     * começa não é sobreposição. O próprio evento é ignorado na edição.
     */
    function sobreposicoesDoEvento(
        evento: { starttime: string; endtime: string; agendas?: number[] },
        data: number,
        ignorar: number | null,
    ): SobreposicaoEvento[] {
        const dia = dias.find((item) => item.data === data);
        if (!dia || evento.starttime === '' || evento.endtime === ''
                || evento.endtime <= evento.starttime) {
            return [];
        }
        const minhas = evento.agendas?.length ? evento.agendas : agendaids;
        return dia.eventos
            .map((outro, indice) => ({ outro, indice }))
            .filter(({ outro, indice }) => indice !== ignorar
                && outro.starttime !== '' && outro.endtime !== ''
                && outro.starttime < evento.endtime && outro.endtime > evento.starttime)
            .map(({ outro }) => ({
                data,
                inicio: evento.starttime > outro.starttime ? evento.starttime : outro.starttime,
                fim: evento.endtime < outro.endtime ? evento.endtime : outro.endtime,
                nome: outro.name,
                agendas: rotuloAgendasConflito(minhas,
                    outro.agendas?.length ? outro.agendas : agendaids),
            }));
    }
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let aviso = $state('');
    // Uma ou mais agendas: o que é montado no rascunho é gravado em todas as
    // agendas selecionadas (cada agenda tem a sua programação).
    let agendaids = $state<number[]>([]);
    let modalidadeid = $state(0);
    // Cursos acadêmicos cadastrados no plugin (etapa Agenda), vindos da API.
    // O filtro lista **todos**, não só os que já têm agenda: a tela exige o
    // curso antes de mostrar as agendas, então um curso ainda sem agenda ficaria
    // inalcançável aqui — era o que escondia o curso recém-cadastrado.
    let cursos = $state<{ id: number; title: string; sigla: string }[]>([]);
    // Filtro do seletor de agendas pelo curso acadêmico do cadastro da agenda
    // (etapa Agenda): 0 = nenhum curso escolhido (a agenda só aparece depois da
    // escolha), -1 = agendas sem curso. O filtro só recorta a lista; a agenda
    // continua cadastrada e volta quando o curso é escolhido de novo.
    let cursoFiltro = $state(0);
    // Rótulo igual ao do servidor (rotulo_curso): Título (SIGLA).
    let cursosFiltro = $derived(cursos.map((curso) => ({
        id: curso.id,
        nome: curso.sigla ? `${curso.title} (${curso.sigla})` : curso.title,
    })));
    let agendasFiltradas = $derived(
        cursoFiltro === 0 ? []
            : cursoFiltro === -1 ? agendas.filter((agenda) => Number(agenda.cursoid ?? 0) <= 0)
                : agendas.filter((agenda) => Number(agenda.cursoid ?? 0) === cursoFiltro),
    );

    // Opções do seletor com o curso de cada agenda: duas agendas de mesmo
    // Título em cursos diferentes precisam ser distinguíveis na escolha.
    let opcoesAgendas = $derived(agendasFiltradas.map((agenda) => ({
        id: agenda.id,
        nome: agenda.cursonome
            ? `${agenda.title || agenda.name} — ${agenda.cursonome}`
            : (agenda.title || agenda.name),
    })));

    /**
     * Troca o filtro e tira da seleção a agenda que deixou de aparecer na lista
     * ou quando o curso volta ao estado inicial (a agenda fica escondida).
     */
    function filtrarAgendas(valor: number): void {
        cursoFiltro = valor;
        if (valor === 0) {
            agendaids = [];
            return;
        }
        const permitidas = new Set(agendas
            .filter((agenda) => valor === -1
                ? Number(agenda.cursoid ?? 0) <= 0
                : Number(agenda.cursoid ?? 0) === valor)
            .map((agenda) => agenda.id));
        agendaids = agendaids.filter((id) => permitidas.has(id));
    }
    let dias = $state<DiaRascunho[]>([]);
    // Eventos dos dias desmarcados: remarcar o dia devolve o rascunho como estava.
    let eventosGuardados = $state<Map<number, EventoRascunho[]>>(new Map());
    // Versão carregada de cada agenda: o salvamento recusa (409) quando outra
    // pessoa gravou a programação no meio do caminho.
    const versoes = new Map<number, number>();
    let referencia = $state<Date>(inicioDoMes(new Date()));
    let confirmar = $state(false);

    // Importação de iCalendar (.ics): a leitura só alimenta o rascunho da agenda;
    // gravar continua sendo o Salvar do formulário, com confirmação e auditoria.
    let icalUrl = $derived(urlArquivo(config, 'ical.php'));
    let dialogoIcal: HTMLDialogElement | undefined = $state();
    let entradaIcal: HTMLInputElement | undefined = $state();
    let arquivoIcal = $state<File | null>(null);
    let analisandoIcal = $state(false);
    let erroIcal = $state('');
    let previaIcal = $state<PreviaIcal | null>(null);
    let exportandoIcal = $state(false);

    // A programação da agenda escolhida: carregada para edição dos dias/eventos.
    let carregandoProgramacao = $state(false);
    let requisicaoProgramacao = 0;

    // Dia aberto no modal de detalhes e evento em edição no modal central.
    let diaAberto = $state<number | null>(null);
    let dialogoDia: HTMLDialogElement | undefined = $state();
    let eventoEmEdicao = $state<number | null | undefined>(undefined);
    let formEvento = $state<EventoRascunho>({
        name: '',
        starttime: '',
        endtime: '',
        unidadeids: [],
        cursoid: 0,
        projetoid: 0,
        subturmaids: [],
        docenteids: [],
    });
    let dialogoEvento: HTMLDialogElement | undefined = $state();
    let paraExcluir = $state<{ dia: number; indice: number; nome: string } | null>(null);

    // Sobreposição do evento em edição calculada sobre o rascunho do dia: a
    // tela avisa onde e entre quais agendas o choque acontece, sem bloquear a
    // gravação (a decisão de manter o encontro simultâneo é da gestão).
    let conflitosEvento = $derived.by(() => {
        if (diaAberto === null) {
            return [];
        }
        const ignorar = typeof eventoEmEdicao === 'number' ? eventoEmEdicao : null;
        return sobreposicoesDoEvento(formEvento, diaAberto, ignorar);
    });

    // Estudantes das subturmas marcadas no evento: o modal mostra quem participa do
    // encontro (o snapshot `userids` de cada subturma é resolvido no servidor).
    let usuariosSubturmas = $state<{ id: number; nome: string; email?: string }[]>([]);
    let carregandoUsuarios = $state(false);
    let requisicaoUsuarios = 0;
    // Dias selecionados: a lista de cards também pagina de 5 em 5 (§6).
    let paginaDias = $state(1);
    let paginasDias = $derived(totalPaginas(dias));
    let diasVisiveis = $derived(paginar(dias, paginaDias));

    // Estudantes das subturmas: a lista do modal é paginada de 5 em 5 (§6).
    let paginaEstudantes = $state(1);
    let paginasEstudantes = $derived(totalPaginas(usuariosSubturmas));
    let estudantesVisiveis = $derived(paginar(usuariosSubturmas, paginaEstudantes));

    // Docentes com designação em vigor na unidade didática do evento: o modal
    // mostra quem está habilitado no encontro (a designação é editada no atalho
    // próprio da Gestão, não aqui).
    let docentesUnidade = $state<{ id: number; nome: string; username: string }[]>([]);
    let carregandoDocentesUnidade = $state(false);
    let requisicaoDocentes = 0;

    let modalidadeEscolhido = $derived(modalidades.find((modalidade) => modalidade.id === modalidadeid) ?? null);
    let diaDetalhe = $derived(dias.find((dia) => dia.data === diaAberto) ?? null);
    let celulas = $derived(montarCalendario(referencia));
    let rotuloMes = $derived(mesAno(referencia));
    let selecionados = $derived(dias.map((dia) => dia.data));

    /**
     * Curso vinculado à agenda em edição: o curso padrão do evento.
     *
     * A agenda carrega o curso acadêmico do plugin (etapa Agenda); o evento
     * nasce com esse curso para herdar o projeto, a turma e as subturmas sem
     * uma nova escolha.
     */
    let cursoDaAgenda = $derived(
        agendas.find((agenda) => agendaids.includes(agenda.id) && Number(agenda.cursoid) > 0) ?? null,
    );

    function mesAnterior(): void {
        referencia = mesAnteriorDe(referencia);
    }

    function mesSeguinte(): void {
        referencia = mesSeguinteDe(referencia);
    }

    /** Eventos da programação do dia, contando também o rascunho de dia desmarcado. */
    function totalEventosDoDia(data: number): number {
        const dia = dias.find((item) => item.data === data);
        return dia ? dia.eventos.length : (eventosGuardados.get(data) ?? []).length;
    }

    /** Nome acessível do dia: data e eventos da programação. */
    function rotuloDiaProgramacao(celula: Celula): string {
        const total = totalEventosDoDia(celula.data);
        return `${dataCurta(celula.data)}${total > 0 ? `, ${total} evento(s) da programação` : ''}`;
    }

    /**
     * Carrega a programação da agenda escolhida para edição.
     *
     * Como só existe uma programação por agenda, os dias e eventos gravados
     * entram direto no rascunho: podem ser editados, removidos ou completados
     * com a modalidade de horários.
     */
    async function carregarProgramacaoAgenda(): Promise<void> {
        const pedidas = [...agendaids];
        const requisicao = ++requisicaoProgramacao;
        erro = '';
        aviso = '';
        if (pedidas.length === 0) {
            carregandoProgramacao = false;
            modalidadeid = 0;
            dias = [];
            return;
        }

        carregandoProgramacao = true;
        // Uma consulta por agenda selecionada: o rascunho é a união dos dias e dos
        // eventos, sem duplicar o que é idêntico (mesmo nome e horário).
        const respostas = await Promise.all(pedidas.map((agenda) =>
            operationApi<{ registro: DetalheProgramacao | null }>(
                config.apiUrl, config.sesskey, 'programacao_por_agenda', { agendaid: agenda },
            )));
        // Resposta atrasada de uma seleção já trocada não pode sobrescrever a tela.
        if (requisicao !== requisicaoProgramacao) {
            return;
        }
        carregandoProgramacao = false;
        const falha = respostas.find((resposta) => !resposta.ok);
        if (falha) {
            erro = falha.error;
            dias = [];
            modalidadeid = 0;
            return;
        }

        // A modalidade é a da primeira agenda que já tem programação gravada.
        const registros = respostas.map((resposta) => (resposta.ok ? resposta.registro : null));
        // Só sobrescreve a versão das agendas recarregadas: limpar o mapa
        // inteiro faria uma agenda já carregada salvar com versão 0 (sem 409).
        registros.forEach((registroAtual, indice) => {
            const versaoAtual = Number((registroAtual as { timemodified?: number } | null)?.timemodified ?? 0);
            if (versaoAtual > 0) {
                versoes.set(pedidas[indice], versaoAtual);
            }
        });
        modalidadeid = registros
            .map((registroAtual) => Number(registroAtual?.modalidadeid ?? 0))
            .find((id) => id > 0) ?? 0;
        // A carga é a fonte da verdade: nada de restaurar eventos de um estado anterior.
        eventosGuardados = new Map();
        const porData = new Map<number, EventoRascunho[]>();
        for (const [indice, registroAtual] of registros.entries()) {
            const origem = pedidas[indice];
            for (const dia of registroAtual?.dias ?? []) {
                // O dia é uma data do calendário, não um instante: o banco guarda
                // o timestamp no fuso do site e a grade usa a meia-noite local
                // do navegador. Casar pelo timestamp bruto escondia o dia quando
                // os fusos diferem (00:00 em Europe/London ≠ 00:00 em São Paulo).
                const dataDia = dia.datacalendario ? chaveDoDia(dia.datacalendario) : dia.data;
                if (dataDia <= 0) {
                    continue;
                }
                const eventos = porData.get(dataDia) ?? [];
                for (const evento of dia.eventos as ProgramacaoEvento[]) {
                    const repetido = eventos.find((item) => item.name === evento.name
                        && item.starttime === evento.starttime && item.endtime === evento.endtime);
                    if (repetido) {
                        // O mesmo evento veio de outra agenda: a linha guarda onde ele está.
                        repetido.agendas = [...(repetido.agendas ?? []), origem];
                        continue;
                    }
                    eventos.push({
                        name: evento.name,
                        starttime: evento.starttime,
                        endtime: evento.endtime,
                        unidadeids: [...evento.unidadeids],
                        cursoid: Number(evento.cursoid ?? 0),
                        projetoid: Number(evento.projetoid ?? 0),
                        subturmaids: [...(evento.subturmaids ?? [])],
                        docenteids: [...(evento.docenteids ?? [])],
                        docentes: [...(evento.docentes ?? [])],
                        agendas: [origem],
                    });
                }
                porData.set(dataDia, eventos);
            }
        }
        dias = [...porData.entries()]
            .map(([data, eventos]) => ({ data, eventos }))
            .sort((a, b) => a.data - b.data);
        paginaDias = 1;
        // O calendário abre sempre no mês atual, mesmo quando a agenda tem
        // programação gravada em outro mês: trocar de mês é ação do usuário.
        referencia = inicioDoMes(new Date());
    }

    $effect(() => {
        // Trocar as agendas carrega a programação delas para o rascunho.
        agendaids.join(',');
        void carregarProgramacaoAgenda();
    });

    $effect(() => {
        // Trocar as subturmas marcadas no evento recarrega os estudantes do modal.
        const ids = formEvento.subturmaids;
        const projetoid = formEvento.projetoid;
        paginaEstudantes = 1;
        if (ids.length === 0 || projetoid <= 0) {
            usuariosSubturmas = [];
            return;
        }
        void carregarUsuariosSubturmas(projetoid, ids);
    });

    /**
     * Marca ou desmarca o dia direto no calendário, sem abrir diálogo.
     *
     * Os eventos do dia e o botão Novo evento ficam no botão Detalhes da
     * lista de dias selecionados; assim a seleção em lote continua rápida.
     */
    function alternarDia(data: number): void {
        aviso = '';
        const dia = dias.find((item) => item.data === data);
        if (dia) {
            // Desmarcar não apaga o rascunho do dia: os eventos ficam guardados e
            // voltam ao remarcar (antes o dia reaparecia vazio e o salvamento
            // apagava os eventos já gravados da agenda).
            eventosGuardados = new Map(eventosGuardados).set(data, dia.eventos);
            dias = dias.filter((item) => item.data !== data);
            if (diaAberto === data) {
                fecharDia();
            }
            return;
        }
        const guardados = (eventosGuardados.get(data) ?? []).map((evento) => ({
            name: evento.name,
            starttime: evento.starttime,
            endtime: evento.endtime,
            unidadeids: [...evento.unidadeids],
            cursoid: evento.cursoid,
            projetoid: evento.projetoid,
            subturmaids: [...evento.subturmaids],
            docenteids: [...evento.docenteids],
            docentes: [...(evento.docentes ?? [])],
        }));
        dias = [...dias, { data, eventos: guardados }].sort((a, b) => a.data - b.data);
    }

    /** Copia os eventos da modalidade escolhida para cada dia selecionado. */
    function replicar(): void {
        aviso = '';
        erro = '';
        if (!modalidadeEscolhido) {
            erro = 'Selecione uma modalidade de horários para replicar.';
            return;
        }
        if (dias.length === 0) {
            erro = 'Selecione ao menos um dia no calendário.';
            return;
        }
        dias = dias.map((dia) => {
            const existentes = [...dia.eventos];
            for (const evento of modalidadeEscolhido.eventos) {
                const repetido = existentes.some((item) => item.name === evento.name
                    && item.starttime === evento.starttime && item.endtime === evento.endtime);
                if (!repetido) {
                    existentes.push({
                        name: evento.name,
                        starttime: evento.starttime,
                        endtime: evento.endtime,
                        unidadeids: [],
                        cursoid: 0,
                        projetoid: 0,
                        subturmaids: [],
                        docenteids: [],
                    });
                }
            }
            return { ...dia, eventos: existentes };
        });
        aviso = `Modalidade replicado em ${dias.length} dia(s).`;
    }

    /** Abre o diálogo de importação: os eventos entram na agenda escolhida. */
    async function abrirIcal(): Promise<void> {
        if (agendaids.length === 0) return;
        erroIcal = '';
        previaIcal = null;
        await tick();
        if (dialogoIcal && !dialogoIcal.open) {
            dialogoIcal.showModal();
        }
    }

    function fecharIcal(): void {
        if (dialogoIcal?.open) {
            dialogoIcal.close();
        }
    }

    /** Escolha do arquivo: a prévia anterior deixa de valer. */
    function escolherIcal(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        arquivoIcal = campo.files?.[0] ?? null;
        previaIcal = null;
        erroIcal = '';
    }

    /** Envia o arquivo para leitura (nada é gravado) e mostra a prévia. */
    async function analisarIcal(): Promise<void> {
        if (!arquivoIcal || analisandoIcal) return;
        analisandoIcal = true;
        erroIcal = '';
        previaIcal = null;
        try {
            const corpo = await enviarArquivo<PreviaIcal>(
                icalUrl,
                config.sesskey,
                arquivoIcal,
                'Não foi possível ler o arquivo do calendário.',
            );
            if (!corpo.ok) {
                erroIcal = corpo.error;
                return;
            }
            previaIcal = corpo;
        } finally {
            analisandoIcal = false;
        }
    }

    /**
     * Mescla os eventos lidos no rascunho da agenda, sem duplicar o que já está lá.
     *
     * O arquivo não grava nada: os dias entram selecionados no calendário e o
     * Salvar do formulário grava a programação da agenda, como sempre.
     */
    function importarIcal(): void {
        if (!previaIcal) return;
        const mapa = new Map<number, EventoRascunho[]>();
        for (const dia of dias) {
            mapa.set(dia.data, dia.eventos.map((evento) => ({ ...evento, unidadeids: [...evento.unidadeids] })));
        }
        // Dia desmarcado guarda o rascunho: o que veio do arquivo se soma a ele.
        const guardados = new Map(eventosGuardados);
        let importados = 0;
        for (const dia of previaIcal.dias) {
            const atuais = mapa.get(dia.data)
                ?? (guardados.get(dia.data) ?? []).map((evento) => ({ ...evento, unidadeids: [...evento.unidadeids] }));
            guardados.delete(dia.data);
            for (const evento of dia.eventos) {
                const repetido = atuais.some((item) => item.name === evento.name
                    && item.starttime === evento.starttime && item.endtime === evento.endtime);
                if (repetido) {
                    continue;
                }
                atuais.push({ ...evento, unidadeids: [], cursoid: 0, projetoid: 0, subturmaids: [], docenteids: [] });
                importados++;
            }
            atuais.sort((a, b) => a.starttime.localeCompare(b.starttime));
            mapa.set(dia.data, atuais);
        }
        eventosGuardados = guardados;
        dias = [...mapa.entries()]
            .map(([data, eventos]) => ({ data, eventos }))
            .sort((a, b) => a.data - b.data);
        const primeiro = previaIcal.dias[0]?.data;
        if (primeiro) {
            referencia = inicioDoMes(new Date(primeiro * 1000));
        }
        erro = '';
        aviso = importados > 0
            ? `${importados} evento(s) importado(s) em ${previaIcal.dias.length} dia(s). Revise o calendário e clique em Salvar para gravar.`
            : 'Os eventos do arquivo já estão no calendário desta agenda.';
        previaIcal = null;
        arquivoIcal = null;
        if (entradaIcal) {
            entradaIcal.value = '';
        }
        fecharIcal();
    }

    /**
     * Baixa o .ics da programação gravada da agenda escolhida.
     *
     * A exportação lê o registro no servidor: o arquivo traz o que está salvo,
     * não o rascunho da tela (as alterações pendentes entram depois do Salvar).
     */
    async function exportarIcal(): Promise<void> {
        if (exportandoIcal) return;
        erro = '';
        // A exportação é de uma programação gravada: com mais de uma agenda escolhida,
        // o usuário escolhe qual delas baixar.
        if (agendaids.length !== 1) {
            erro = 'Selecione uma única agenda para exportar o .ics dela.';
            return;
        }
        exportandoIcal = true;
        const r = await operationApi<{ nome: string; conteudo: string; eventos: number }>(
            config.apiUrl, config.sesskey, 'programacao_exportar_ics', { agendaid: agendaids[0] },
        );
        exportandoIcal = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        baixarArquivo(r.nome, r.conteudo, TIPO_ICAL);
        aviso = `Arquivo ${r.nome} exportado com ${r.eventos} evento(s) da programação gravada.`;
    }

    async function abrirDia(data: number): Promise<void> {
        diaAberto = data;
        await tick();
        if (dialogoDia && !dialogoDia.open) {
            dialogoDia.showModal();
        }
    }

    function fecharDia(): void {
        diaAberto = null;
        if (dialogoDia?.open) {
            dialogoDia.close();
        }
    }

    async function abrirEvento(indice: number | null): Promise<void> {
        if (!diaDetalhe) return;
        erro = '';
        if (indice === null) {
            formEvento = {
                name: '',
                starttime: '',
                endtime: '',
                unidadeids: [],
                cursoid: 0,
                projetoid: 0,
                subturmaids: [],
                docenteids: [],
                // Evento novo: ainda não está em nenhuma agenda; o rodapé do modal
                // mostra em quais agendas selecionadas ele será criado.
                agendas: [],
            };
        } else {
            const evento = diaDetalhe.eventos[indice];
            formEvento = {
                name: evento.name,
                starttime: evento.starttime,
                endtime: evento.endtime,
                unidadeids: [...evento.unidadeids],
                cursoid: Number(evento.cursoid ?? 0),
                projetoid: Number(evento.projetoid ?? 0),
                subturmaids: [...(evento.subturmaids ?? [])],
                docenteids: [...(evento.docenteids ?? [])],
                docentes: [...(evento.docentes ?? [])],
                agendas: [...(evento.agendas ?? [])],
            };
        }
        // Evento anterior ao projeto no evento: a unidade gravada indica o projeto
        // (o primeiro que oferece todas elas). O curso da agenda complementa o
        // que faltar.
        projetoEvento = formEvento.projetoid;
        if (projetoEvento <= 0 && formEvento.unidadeids.length > 0) {
            const escolhidas = formEvento.unidadeids;
            const dono = projetos.find((projeto) => escolhidas.every((id) => projeto.unidadeids.includes(id)));
            projetoEvento = dono?.id ?? 0;
        }
        // Evento sem curso (novo ou anterior ao dropdown): o curso padrão é o da
        // agenda, que já traz o projeto pedagógico, a turma e as subturmas. Na
        // edição só o curso e o projeto entram — a unidade e as subturmas
        // gravadas no evento continuam como estavam, e o curso da agenda não
        // pode tirar do projeto uma unidade já escolhida.
        if (formEvento.cursoid <= 0 && cursoDaAgenda) {
            const agendaCurso = Number(cursoDaAgenda.cursoid);
            const chave = cursosDoEvento.find((curso) => {
                if (curso.id !== agendaCurso || (projetoEvento > 0 && curso.projetoid !== projetoEvento)) {
                    return false;
                }
                const projeto = projetos.find((item) => item.id === curso.projetoid);
                return formEvento.unidadeids.every((id) => (projeto?.unidadeids ?? []).includes(id));
            })?.chave;
            if (chave) {
                if (indice === null) {
                    escolherCursoEvento(chave);
                } else {
                    const curso = cursosDoEvento.find((item) => item.chave === chave);
                    if (curso) {
                        cursoEvento = curso.chave;
                        projetoEvento = curso.projetoid;
                        formEvento = {
                            ...formEvento,
                            cursoid: curso.id,
                            projetoid: curso.projetoid,
                        };
                    }
                }
            }
        }
        // Subturmas herdadas pelo curso entram marcadas por padrão: na edição,
        // um evento ainda sem subturma recebe todas as herdadas do projeto do
        // curso. Uma seleção já gravada (mesmo parcial) é preservada.
        if (formEvento.subturmaids.length === 0) {
            formEvento = {
                ...formEvento,
                subturmaids: subturmasDoProjeto.map((subturma) => subturma.id),
            };
        }
        // O curso é reencontrado pela opção correspondente; o evento anterior ao
        // dropdown (sem curso) fica com a seleção vazia e mantém o projeto gravado.
        cursoEvento = cursosDoEvento.find((curso) => curso.id === formEvento.cursoid
            && (projetoEvento <= 0 || curso.projetoid === projetoEvento))?.chave ?? '';
        paginaEstudantes = 1;
        eventoEmEdicao = indice;
        await tick();
        if (dialogoEvento && !dialogoEvento.open) {
            dialogoEvento.showModal();
        }
    }

    /**
     * Curso do evento: o projeto pedagógico é herdado dele.
     *
     * O projeto define as unidades didáticas, a turma e as subturmas: trocar de
     * curso refaz a seleção a partir das subturmas herdadas do projeto dele,
     * porque manter a anterior misturaria turmas de projetos diferentes.
     */
    function escolherCursoEvento(chave: string): void {
        cursoEvento = chave;
        const curso = cursosDoEvento.find((item) => item.chave === chave);
        const projetoid = curso?.projetoid ?? 0;
        const projeto = projetos.find((item) => item.id === projetoid);
        const permitidas = new Set(projeto?.unidadeids ?? []);
        projetoEvento = projetoid;
        formEvento = {
            ...formEvento,
            cursoid: curso?.id ?? 0,
            projetoid,
            unidadeids: formEvento.unidadeids.filter((id) => permitidas.has(id)),
            subturmaids: (projeto?.subturmas ?? []).map((subturma) => subturma.id),
        };
    }

    /** Mantém ou remove uma subturma herdada no evento. */
    function alternarSubturmaEvento(subturmaid: number): void {
        const atuais = new Set(formEvento.subturmaids);
        if (atuais.has(subturmaid)) {
            atuais.delete(subturmaid);
        } else {
            atuais.add(subturmaid);
        }
        // A ordem das herdadas é a da lista: o envio não depende dela, mas o
        // rascunho fica estável entre abrir e salvar.
        formEvento.subturmaids = subturmasDoProjeto
            .map((subturma) => subturma.id)
            .filter((id) => atuais.has(id));
    }

    /** Estudantes das subturmas marcadas no evento (nomes resolvidos na API). */
    async function carregarUsuariosSubturmas(projetoid: number, ids: number[]): Promise<void> {
        const requisicao = ++requisicaoUsuarios;
        carregandoUsuarios = true;
        const r = await operationApi<{ usuarios: { id: number; nome: string; email?: string }[] }>(
            config.apiUrl, config.sesskey, 'usuarios_subturmas', { projetoid, ids },
        );
        if (requisicao !== requisicaoUsuarios) {
            return;
        }
        carregandoUsuarios = false;
        usuariosSubturmas = r.ok ? r.usuarios : [];
    }

    /** Unidade didática do evento: uma só, escolhida depois do projeto. */
    function escolherUnidadeEvento(unidadeid: number): void {
        formEvento.unidadeids = unidadeid > 0 ? [unidadeid] : [];
        // Os docentes vinculados são da unidade anterior: trocar a unidade limpa
        // a seleção e os designados da nova unidade entram por padrão quando a
        // lista carregar. Na abertura do modal a seleção gravada é preservada.
        formEvento.docenteids = [];
    }

    function fecharEvento(): void {
        eventoEmEdicao = undefined;
        if (dialogoEvento?.open) {
            dialogoEvento.close();
        }
    }

    /**
     * Grava o evento no rascunho do dia aberto e pede a gravação da programação.
     *
     * O rascunho sozinho não vale: o evento só chega ao banco com a
     * programação, então a confirmação é aberta na hora (o servidor repete as
     * validações da agenda, da modalidade e dos dias).
     */
    function salvarEvento(): void {
        if (!diaDetalhe) return;
        erro = '';
        if (formEvento.name.trim() === '') {
            erro = 'Informe o nome do evento.';
            return;
        }
        if (formEvento.starttime === '' || formEvento.endtime === '') {
            erro = 'Informe o horário de início e o horário de término do evento.';
            return;
        }
        if (formEvento.endtime <= formEvento.starttime) {
            erro = 'O horário de término precisa ser depois do horário de início.';
            return;
        }
        const evento: EventoRascunho = {
            name: formEvento.name.trim(),
            starttime: formEvento.starttime,
            endtime: formEvento.endtime,
            unidadeids: [...formEvento.unidadeids],
            cursoid: formEvento.cursoid,
            projetoid: formEvento.projetoid,
            subturmaids: [...formEvento.subturmaids],
            docenteids: [...formEvento.docenteids],
            docentes: formEvento.docenteids.map((id) =>
                docentesUnidade.find((docente) => docente.id === id)?.nome ?? `#${id}`),
            agendas: [...(formEvento.agendas ?? [])],
        };
        dias = dias.map((dia) => {
            if (dia.data !== diaDetalhe.data) return dia;
            const lista = [...dia.eventos];
            if (eventoEmEdicao === null || eventoEmEdicao === undefined) {
                lista.push(evento);
            } else {
                lista[eventoEmEdicao] = evento;
            }
            return { ...dia, eventos: lista };
        });
        fecharEvento();
        // O evento é gravado na programação da agenda: salvar no diálogo do dia
        // também pede a confirmação de gravação, como o Salvar do formulário.
        if (validarProgramacao()) {
            confirmar = true;
        }
    }

    function confirmarExclusaoEvento(): void {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        dias = dias.map((dia) => dia.data === alvo.dia
            ? { ...dia, eventos: dia.eventos.filter((_, indice) => indice !== alvo.indice) }
            : dia);
    }

    /** Valida o rascunho antes de pedir a confirmação; o servidor repete as regras. */
    function validarProgramacao(): boolean {
        aviso = '';
        erro = '';
        if (salvando) {
            return false;
        }
        if (agendaids.length === 0) {
            erro = 'Selecione ao menos uma agenda.';
            return false;
        }
        if (modalidadeid <= 0) {
            erro = 'Selecione a modalidade de horários.';
            return false;
        }
        if (dias.length === 0) {
            erro = 'Selecione ao menos um dia no calendário.';
            return false;
        }
        return true;
    }

    /** Valida o rascunho e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (validarProgramacao()) {
            confirmar = true;
        }
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const diasPayload = dias.map((dia) => ({
            data: dia.data,
            eventos: dia.eventos.map((evento, indice) => ({
                name: evento.name,
                starttime: evento.starttime,
                endtime: evento.endtime,
                unidadeids: evento.unidadeids,
                cursoid: evento.cursoid,
                projetoid: evento.projetoid,
                subturmaids: evento.subturmaids,
                docenteids: evento.docenteids,
                sortorder: indice,
            })),
        }));
        // Uma gravação por agenda: o evento criado no rascunho é gravado em todas as
        // agendas selecionadas (cada agenda tem a sua programação, §16).
        for (const agenda of agendaids) {
            const r = await operationApi<{ id: number }>(
                config.apiUrl, config.sesskey, 'programacao_salvar', {
                    entidade: 'programacao',
                    agendaid: agenda,
                    modalidadeid,
                    // Versão carregada da agenda: evita sobrescrever edição alheia.
                    versao: versoes.get(agenda) ?? 0,
                    dias: diasPayload,
                },
            );
            if (!r.ok) {
                salvando = false;
                erro = r.error;
                return;
            }
        }
        salvando = false;
        aoSalvo(agendaids.length > 1
            ? `Programação atualizada em ${agendaids.length} agendas.`
            : 'Programação da agenda atualizada.');
        await carregarProgramacaoAgenda();
    }

    /**
     * Carrega os docentes designados das unidades do evento.
     *
     * O `pedido` descarta a resposta atrasada de uma unidade que já saiu da
     * seleção — a lista do modal é sempre a da unidade atual.
     */
    async function carregarDocentesUnidade(unidades: number[], pedido: number): Promise<void> {
        const r = await operationApi<{ docentes: { id: number; nome: string; username: string }[] }>(
            config.apiUrl, config.sesskey, 'programacao_docentes', { unidadeids: unidades },
        );
        if (pedido !== requisicaoDocentes) {
            return;
        }
        carregandoDocentesUnidade = false;
        docentesUnidade = r.ok ? r.docentes : [];
        // Todos os designados da unidade entram por padrão no evento novo (ou
        // quando a unidade é trocada); a seleção gravada na edição é preservada.
        if (formEvento.docenteids.length === 0 && docentesUnidade.length > 0) {
            formEvento.docenteids = docentesUnidade.map((docente) => docente.id);
        }
    }

    // A lista acompanha a unidade escolhida no evento (e só com o modal aberto).
    $effect(() => {
        const unidades = [...formEvento.unidadeids];
        const aberto = eventoEmEdicao !== undefined;
        const pedido = ++requisicaoDocentes;
        if (!aberto || unidades.length === 0) {
            docentesUnidade = [];
            carregandoDocentesUnidade = false;
            return;
        }
        carregandoDocentesUnidade = true;
        void carregarDocentesUnidade(unidades, pedido);
    });

    onMount(() => {
        void carregar();
    });

    async function carregar(): Promise<void> {
        const [lista, listaUnidades, listaProjetos] = await Promise.all([
            operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[];
                cursos: { id: number; title: string; sigla: string }[] }>(
                config.apiUrl, config.sesskey, 'programacao_listar',
            ),
            operationApi<{ unidades: { id: number; name: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar',
            ),
            operationApi<{ projetos: {
                id: number;
                title: string;
                unidadeids: number[];
                courseids: number[];
                cursos: { id: number; nome: string }[];
                cursoidsplugin: number[];
                cursosplugin: { id: number; nome: string }[];
                turmas: string[];
                subturmas: { id: number; title: string }[];
            }[] }>(
                config.apiUrl, config.sesskey, 'programacao_projetos',
            ),
        ]);
        if (!lista.ok) {
            erro = lista.error;
            carregando = false;
            return;
        }
        agendas = lista.agendas;
        modalidades = lista.modalidades;
        cursos = lista.cursos ?? [];
        if (listaUnidades.ok) {
            unidades = listaUnidades.unidades.map((unidade) => ({ id: unidade.id, nome: unidade.name }));
        }
        if (listaProjetos.ok) {
            projetos = listaProjetos.projetos ?? [];
        }
        // Ao abrir pelo Editar da lista, a etapa já começa na agenda daquela
        // programação; a carga dos dias é feita pela API por agenda.
        if (registro?.agendaid) {
            const agendaid = Number(registro.agendaid);
            const agenda = agendas.find((item) => item.id === agendaid);
            // Abrir pelo Editar já escolhe o curso da agenda: a seleção de
            // agendas só aparece depois de um curso escolhido.
            cursoFiltro = agenda
                ? (Number(agenda.cursoid ?? 0) > 0 ? Number(agenda.cursoid) : -1)
                : 0;
            agendaids = [agendaid];
        }
        carregando = false;
    }
</script>

<div class="gs-acesso">
    <!-- Todo o formulário (cabeçalho, avisos, calendário e ações) fica no mesmo
         card com accordion; só a lista de programações cadastradas fica fora. -->
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><CalendarWeekOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-prog-cal-titulo">Edição de programação</h3>
            <p class="sys-muted">
                Escolha as agendas, os dias e a modalidade de horários; os eventos entram no calendário.
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if aviso}
        <Alerta tom="sucesso" papel="status">{aviso}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        {#if agendas.length === 0 || modalidades.length === 0}
            <p class="sys-vazio">
                Cadastre ao menos uma agenda e uma modalidade de horário antes de montar a programação.
            </p>
        {/if}

        <form class="gs-acesso-form" aria-labelledby="gs-prog-cal-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Agendas
                </legend>
            <label class="sys-label" for="gs-programacao-curso">Curso</label>
            <select id="gs-programacao-curso" class="sys-campo" value={cursoFiltro}
                onchange={(evento) => filtrarAgendas(Number(evento.currentTarget.value))}>
                <option value={0}>Selecione o curso…</option>
                <option value={-1}>Sem curso</option>
                {#each cursosFiltro as curso (curso.id)}
                    <option value={curso.id}>{curso.nome}</option>
                {/each}
            </select>
            <p class="sys-muted">Escolha o curso para ver as agendas da programação.</p>
            {#if cursoFiltro !== 0}
                <MultiSelect rotulo="Agendas" opcoes={opcoesAgendas}
                    bind:selecionados={agendaids} textoVazio="Nenhuma agenda para este filtro." />
            {/if}
            </fieldset>

            {#if cursoFiltro === 0}
                <p class="sys-vazio">Selecione o curso para ver as agendas da programação.</p>
            {:else if agendaids.length === 0}
                <p class="sys-vazio">Selecione ao menos uma agenda para carregar a programação dela.</p>
            {:else if carregandoProgramacao}
                <p class="sys-muted" role="status" aria-busy="true">Carregando a programação das agendas…</p>
            {:else}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Dias e eventos
                </legend>
            <p class="sys-muted">
                Os eventos já gravados nas agendas selecionadas estão carregados abaixo e podem ser
                editados; salvar grava o mesmo rascunho em todas elas.
            </p>

            <label class="sys-label" for="gs-programacao-modalidade">Modalidade de horários</label>
            <select id="gs-programacao-modalidade" class="sys-campo" bind:value={modalidadeid} disabled={modalidades.length === 0}>
                <option value={0}>Selecione…</option>
                {#each modalidades as modalidade (modalidade.id)}
                    <option value={modalidade.id}>{modalidade.title || modalidade.name}</option>
                {/each}
            </select>

            <!-- A contagem vale para o dia marcado e para o desmarcado (rascunho guardado). -->

            <CalendarioMes titulo="Dias da programação" rotulo={rotuloMes} {celulas} aoAnterior={mesAnterior}
                aoSeguinte={mesSeguinte} aoDia={alternarDia} rotuloDia={rotuloDiaProgramacao}
                selecionado={(data: number) => selecionados.includes(data)}
                contagem={(data: number) => totalEventosDoDia(data)} />

            <p class="gs-calendario-legenda sys-muted">
                Clique em um dia para selecioná-lo; use Detalhes para abrir os eventos e incluir novos.
            </p>

            <div class="gs-replicar">
                <button type="button" class="sys-botao sys-botao-contorno"
                    disabled={!modalidadeEscolhido || dias.length === 0} onclick={replicar}>
                    Replicar modalidade de horários nos dias selecionados
                </button>
                <button type="button" class="sys-botao sys-botao-contorno"
                    disabled={carregandoProgramacao} onclick={abrirIcal}>
                    Importar iCal (.ics)
                </button>
                <button type="button" class="sys-botao sys-botao-contorno"
                    disabled={carregandoProgramacao || exportandoIcal}
                    onclick={() => void exportarIcal()}
                    title="Exporta a programação gravada desta agenda em .ics">
                    Exportar iCal (.ics)
                </button>
                <span class="sys-muted">{dias.length} dia(s) selecionado(s)</span>
            </div>

            {#if dias.length > 0}
                <ul class="gs-dias-lista" aria-label="Dias selecionados">
                    {#each diasVisiveis as dia (dia.data)}
                        <li class="gs-dia-item">
                            <div class="gs-dia-info">
                                <strong>{dataCurta(dia.data)}</strong>
                                <span class="sys-muted">{dia.eventos.length} evento(s)</span>
                            </div>
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                onclick={() => abrirDia(dia.data)}>
                                Detalhes<span class="sr-only"> de {dataCurta(dia.data)}</span>
                            </button>
                        </li>
                    {/each}
                </ul>
                <Paginacao pagina={paginaEfetiva(paginaDias, paginasDias)}
                    paginas={paginasDias} rotulo="Dias selecionados"
                    aoMudar={(nova) => (paginaDias = nova)} />
            {/if}

            </fieldset>

            <div class="gs-acesso-acoes">
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando}
                    aria-busy={salvando}>Salvar</button>
            </div>
            {/if}
        </form>
    {/if}
    </div>
    </details>
</div>

<dialog bind:this={dialogoDia} class="sys-caixa-dialogo gs-modal-largo" aria-labelledby="gs-dia-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDia(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-dia-titulo">
                {diaDetalhe ? dataCurta(diaDetalhe.data) : 'Dia'}
            </h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDia}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">

        {#if diaDetalhe && diaDetalhe.eventos.length === 0}
            <p class="sys-vazio">Nenhum evento da programação neste dia.</p>
        {:else if diaDetalhe}
            <ul class="gs-eventos-dia">
                {#each diaDetalhe.eventos as evento, indice (indice)}
                    {@const conflitos = sobreposicoesDoEvento(evento, diaDetalhe.data, indice)}
                    <li class="gs-evento-dia">
                        <div class="gs-evento-dia-info">
                            <strong>{evento.name}</strong>
                            <span class="sys-muted">{evento.starttime}–{evento.endtime}</span>
                            <span class="gs-evento-unidades">
                                {evento.unidadeids.length > 0
                                    ? evento.unidadeids.map((id) => unidades.find((u) => u.id === id)?.nome ?? `#${id}`).join(', ')
                                    : 'Sem unidade didática'}
                            </span>
                            {#if (evento.docentes ?? []).length > 0}
                                <span class="gs-evento-unidades">
                                    Docentes: {(evento.docentes ?? []).join(', ')}
                                </span>
                            {/if}
                            {#if (evento.agendas ?? []).length > 0}
                                <span class="gs-evento-unidades">
                                    Agenda: {(evento.agendas ?? []).map(nomeAgenda).join(' · ')}
                                </span>
                            {/if}
                            {#if evento.projetoid > 0}
                                <span class="gs-evento-unidades">
                                    {nomesProjetos.get(evento.projetoid) ?? 'Projeto pedagógico'} ·
                                    {evento.subturmaids.length > 0
                                        ? `subturmas: ${evento.subturmaids.map((id) => nomesSubturmas.get(id) ?? `#${id}`).join(', ')}`
                                        : 'sem subturma mantida'}
                                </span>
                            {/if}
                            {#if conflitos.length > 0}
                                <span class="gs-evento-conflito-linha">
                                    <Selo tom="aviso" tamanho="sm">Sobreposição</Selo>
                                    {conflitos.map((conflito) =>
                                        `${dataCurta(conflito.data)} · ${conflito.inicio}–${conflito.fim} · ${conflito.nome} · ${conflito.agendas}`
                                    ).join(' | ')}
                                </span>
                            {/if}
                        </div>
                        <div class="gs-evento-dia-acoes">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                onclick={() => abrirEvento(indice)}>
                                Editar<span class="sr-only"> {evento.name}</span>
                            </button>
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                onclick={() => (paraExcluir = { dia: diaDetalhe.data, indice, nome: evento.name })}>
                                Excluir<span class="sr-only"> {evento.name}</span>
                            </button>
                        </div>
                    </li>
                {/each}
            </ul>
        {/if}

        <div class="sys-dialogo-rodape">
            <button type="button" class="sys-botao sys-botao-primario" onclick={() => abrirEvento(null)}>
                Novo evento
            </button>
        </div>
    </div>
</dialog>

<dialog bind:this={dialogoEvento} class="sys-caixa-dialogo gs-modal-evento" aria-labelledby="gs-evento-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharEvento(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-evento-titulo">
                {eventoEmEdicao === null || eventoEmEdicao === undefined ? 'Novo evento' : 'Editar evento'}
            </h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharEvento}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo gs-evento-form">

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        <label class="sys-label" for="gs-evento-nome">Nome do evento</label>
        <input id="gs-evento-nome" class="sys-campo" type="text" maxlength="255" bind:value={formEvento.name} />

        <!-- Agenda do evento: o rascunho reúne as agendas selecionadas, e salvar grava
             o mesmo evento em todas elas — a linha diz onde ele já está hoje. -->
        {#if eventoEmEdicao === null || eventoEmEdicao === undefined}
            <p class="sys-muted gs-evento-agendas">
                Será criado nas agendas selecionadas: {agendaids.map(nomeAgenda).join(', ')
                    || 'nenhuma agenda selecionada'}.
            </p>
        {:else}
            <p class="sys-muted gs-evento-agendas">
                Agenda(s) do evento: {(formEvento.agendas ?? []).map(nomeAgenda).join(', ')
                    || (agendaids.length > 1 ? 'nenhuma agenda selecionada' : nomeAgenda(agendaids[0]))}.
                {#if agendaids.length > 1}
                    Ao salvar, o evento é gravado nas {agendaids.length} agendas selecionadas.
                {/if}
            </p>
        {/if}

        {#if conflitosEvento.length > 0}
            <Alerta tom="aviso" papel="status">
                <strong>Sobreposição de horário</strong>
                <ul class="gs-conflitos">
                    {#each conflitosEvento as conflito, i (i)}
                        <li>
                            {dataCurta(conflito.data)} · {conflito.inicio}–{conflito.fim} · {conflito.nome}
                            · Agendas: {conflito.agendas}
                        </li>
                    {/each}
                </ul>
            </Alerta>
        {/if}

        <div class="gs-evento-horarios">
            <div>
                <label class="sys-label" for="gs-evento-inicio">Início</label>
                <input id="gs-evento-inicio" class="sys-campo" type="time" bind:value={formEvento.starttime} />
            </div>
            <div>
                <label class="sys-label" for="gs-evento-fim">Término</label>
                <input id="gs-evento-fim" class="sys-campo" type="time" bind:value={formEvento.endtime} />
            </div>
        </div>

        <label class="sys-label" for="gs-evento-curso">Curso</label>
        <select id="gs-evento-curso" class="sys-selecao" value={cursoEvento}
            onchange={(evento) => escolherCursoEvento(evento.currentTarget.value)}>
            <option value="">Selecione o curso…</option>
            {#each cursosDoEvento as curso (curso.chave)}
                <option value={curso.chave}>{curso.nome}</option>
            {/each}
        </select>

        {#if projetoEvento > 0}
            <div class="gs-evento-heranca">
                <span class="sys-label" id="gs-evento-projeto">Projeto pedagógico herdado</span>
                <p class="gs-evento-turma" aria-labelledby="gs-evento-projeto">
                    {nomesProjetos.get(projetoEvento) ?? `#${projetoEvento}`}
                </p>

                <span class="sys-label" id="gs-evento-turma">Turma herdada</span>
                <p class="gs-evento-turma" aria-labelledby="gs-evento-turma">
                    {turmasDoProjeto.length > 0
                        ? turmasDoProjeto.join(', ')
                        : 'O projeto não tem turma no vínculo do curso.'}
                </p>

                <span class="sys-label" id="gs-evento-subturmas">Subturmas herdadas</span>
                {#if subturmasDoProjeto.length > 0}
                    <ul class="gs-subturmas" aria-labelledby="gs-evento-subturmas">
                        {#each subturmasDoProjeto as subturma (subturma.id)}
                            <li>
                                <label class="gs-subturma">
                                    <input type="checkbox"
                                        checked={formEvento.subturmaids.includes(subturma.id)}
                                        onchange={() => alternarSubturmaEvento(subturma.id)} />
                                    {subturma.title}
                                </label>
                            </li>
                        {/each}
                    </ul>
                    <p class="sys-muted">
                        {formEvento.subturmaids.length} de {subturmasDoProjeto.length} subturma(s)
                        mantida(s) no evento. Desmarque a subturma que não participa deste encontro.
                    </p>

                    {#if formEvento.subturmaids.length > 0}
                        <span class="sys-label" id="gs-evento-estudantes">
                            Estudantes das subturmas ({usuariosSubturmas.length})
                        </span>
                        {#if carregandoUsuarios}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando os estudantes…</p>
                        {:else if usuariosSubturmas.length === 0}
                            <p class="sys-muted">Nenhum estudante nas subturmas selecionadas.</p>
                        {:else}
                            <ul class="gs-evento-estudantes" aria-labelledby="gs-evento-estudantes">
                                {#each estudantesVisiveis as usuario (usuario.id)}
                                    <li>{usuario.nome}</li>
                                {/each}
                            </ul>
                            <Paginacao pagina={paginaEfetiva(paginaEstudantes, paginasEstudantes)}
                                paginas={paginasEstudantes} rotulo="Estudantes das subturmas"
                                aoMudar={(nova) => (paginaEstudantes = nova)} />
                        {/if}
                    {/if}
                {:else}
                    <p class="sys-muted">Nenhuma subturma cadastrada nas turmas deste projeto.</p>
                {/if}
            </div>
        {/if}

        <label class="sys-label" for="gs-evento-unidade">Unidade didática</label>
        <select id="gs-evento-unidade" class="sys-selecao" disabled={projetoEvento <= 0}
            value={formEvento.unidadeids[0] ?? 0}
            onchange={(evento) => escolherUnidadeEvento(Number(evento.currentTarget.value))}>
            <option value={0}>
                {projetoEvento <= 0 ? 'Selecione o curso primeiro…' : 'Selecione a unidade didática…'}
            </option>
            {#each unidadesDoProjeto as unidade (unidade.id)}
                <option value={unidade.id}>{unidade.nome}</option>
            {/each}
        </select>

        <!-- Docentes designados: a designação em vigor da unidade didática do
             evento, escolhida no multiselect e gravada com o evento (o cadastro
             é do atalho Designação). -->
        {#if formEvento.unidadeids.length === 0}
            <span class="sys-label">Docentes designados</span>
            <p class="sys-muted">Escolha a unidade didática para selecionar os docentes designados.</p>
        {:else if carregandoDocentesUnidade}
            <span class="sys-label">Docentes designados</span>
            <p class="sys-muted" role="status" aria-busy="true">Carregando os docentes…</p>
        {:else if docentesUnidade.length === 0}
            <span class="sys-label">Docentes designados</span>
            <p class="sys-muted">Nenhuma designação em vigor para a unidade didática do evento.</p>
        {:else}
            <MultiSelect rotulo="Docentes designados"
                opcoes={docentesUnidade.map((docente) => ({
                    id: docente.id,
                    nome: `${docente.nome} (${docente.username})`,
                }))}
                bind:selecionados={formEvento.docenteids}
                textoVazio="Nenhuma designação em vigor para a unidade didática do evento." />
            <p class="sys-muted">Os docentes escolhidos ficam vinculados ao evento.</p>
        {/if}

        <div class="sys-dialogo-rodape">
            <button type="button" class="sys-botao sys-botao-contorno" onclick={fecharEvento}>Cancelar</button>
            <button type="button" class="sys-botao sys-botao-primario" onclick={salvarEvento}>Salvar evento</button>
        </div>
    </div>
</dialog>

<dialog bind:this={dialogoIcal} class="sys-caixa-dialogo gs-modal-largo" aria-labelledby="gs-ical-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharIcal(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ical-titulo">Importar iCal (.ics)</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharIcal}>
            Fechar
        </button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo gs-ical">

        <p class="sys-muted">
            Envie o arquivo de calendário (<strong>.ics</strong> ou <strong>.ical</strong>) com os eventos da
            agenda. Os eventos entram no calendário como rascunho: nada é gravado antes de
            <strong>Salvar</strong> a programação.
        </p>

        {#if erroIcal}
            <Alerta tom="erro" papel="alert">{erroIcal}</Alerta>
        {/if}

        <form class="gs-campos" onsubmit={(evento) => { evento.preventDefault(); void analisarIcal(); }}>
            <label class="sys-label" for="gs-ical-arquivo">Arquivo do calendário</label>
            <input id="gs-ical-arquivo" class="sys-campo" type="file" accept=".ics,.ical,text/calendar"
                bind:this={entradaIcal} onchange={escolherIcal} disabled={analisandoIcal} />
            <p class="sys-muted">
                Até 5 MB. Eventos de dia inteiro e eventos cancelados não entram, e das recorrências só a
                primeira ocorrência é importada — a programação grava dia, início e término de cada evento.
            </p>
            <div class="sys-dialogo-rodape">
                <button type="submit" class="sys-botao sys-botao-contorno"
                    disabled={!arquivoIcal || analisandoIcal} aria-busy={analisandoIcal}>
                    Analisar arquivo
                </button>
            </div>
        </form>

        {#if analisandoIcal}
            <p class="sys-muted" role="status" aria-busy="true">Lendo o arquivo do calendário…</p>
        {/if}

        {#if previaIcal}
            <p class="sys-muted" role="status">
                {previaIcal.arquivo}: {previaIcal.total} evento(s) em {previaIcal.dias.length} dia(s).
            </p>

            {#if previaIcal.avisos.length > 0}
                <Alerta tom="aviso" papel="status">
                    <ul class="gs-ical-avisos">
                        {#each previaIcal.avisos as avisoIcal, i (i)}
                            <li>{avisoIcal}</li>
                        {/each}
                    </ul>
                </Alerta>
            {/if}

            <ul class="gs-ical-dias" aria-label="Eventos lidos do arquivo">
                {#each previaIcal.dias as dia (dia.data)}
                    <li>
                        <div class="gs-ical-dia-info">
                            <strong>{dataCurta(dia.data)}</strong>
                            <span class="sys-muted">{dia.eventos.length} evento(s)</span>
                        </div>
                        <ul class="gs-ical-eventos">
                            {#each dia.eventos as evento, i (i)}
                                <li>{evento.name} · {evento.starttime}–{evento.endtime}</li>
                            {/each}
                        </ul>
                    </li>
                {/each}
            </ul>

            <div class="sys-dialogo-rodape">
                <button type="button" class="sys-botao sys-botao-primario" onclick={importarIcal}>
                    Importar para o calendário
                </button>
            </div>
        {/if}
    </div>
</dialog>

<DialogoConfirmacao aberto={paraExcluir !== null} titulo="Excluir evento"
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.nome}" do dia ${dataCurta(paraExcluir.dia)}? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir" aoConfirmar={confirmarExclusaoEvento}
    aoCancelar={() => (paraExcluir = null)} />

<DialogoConfirmacao aberto={confirmar} titulo="Salvar programação"
    mensagem={`Gravar ${dias.length} dia(s) com os eventos montados para a agenda selecionada?`}
    textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmar = false)} />

<style>
    .gs-calendario-legenda {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
        font-size: 0.8rem;
    }
    .gs-replicar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
        margin-top: 0.4rem;
    }
    .gs-eventos-dia {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-evento-dia {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-evento-dia-info {
        display: grid;
        gap: 0.15rem;
    }
    .gs-evento-dia-info {
        grid-template-columns: auto auto;
        align-items: baseline;
        column-gap: 0.6rem;
    }
    .gs-evento-unidades {
        grid-column: 1 / -1;
        font-size: 0.85rem;
        color: var(--sys-muted);
    }
    .gs-evento-conflito-linha {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.82rem;
    }
    .gs-conflitos {
        margin: 0.25rem 0 0;
        padding-left: 1.2rem;
    }
    .gs-evento-dia-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
    /* `.gs-modal-largo` fica em `gestao/app.css`: a lista de presença e o diário
       abrem o mesmo modal do dia. O evento tem mais campos (curso, projeto,
       subturmas e docentes) e abre mais largo. */
    .gs-modal-evento {
        width: min(880px, calc(100vw - 2rem));
    }
    .gs-evento-form {
        display: grid;
        gap: 0.5rem;
    }
    .gs-evento-horarios {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 0.5rem;
    }
    .gs-evento-heranca {
        display: grid;
        gap: 0.25rem;
        padding: 0.6rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-evento-turma {
        margin: 0;
        font-size: 0.9rem;
    }
    .gs-subturmas {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.2rem;
    }
    .gs-subturma {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.9rem;
    }
    /* Estudantes das subturmas marcadas no evento: lista curta e rolável. */
    .gs-evento-estudantes {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.15rem;
        max-height: 12rem;
        overflow: auto;
        font-size: 0.9rem;
    }
    .gs-ical {
        display: grid;
        gap: 0.6rem;
    }
    .gs-ical-avisos,
    .gs-ical-eventos {
        list-style: none;
        margin: 0.25rem 0 0;
        padding: 0;
        display: grid;
        gap: 0.15rem;
    }
    .gs-ical-dias {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
        max-height: 22rem;
        overflow-y: auto;
    }
    .gs-ical-dias > li {
        display: grid;
        gap: 0.2rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-ical-dia-info {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.5rem;
    }
    .gs-ical-eventos {
        font-size: 0.85rem;
    }
</style>
