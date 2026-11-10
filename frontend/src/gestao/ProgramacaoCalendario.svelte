<script lang="ts">
    import { onMount, tick } from 'svelte';

    import { operationApi } from '../lib/api';
    import { chaveDoDia, mesAnterior as mesAnteriorDe, inicioDoMes, mesSeguinte as mesSeguinteDe, montarCalendario, type Celula } from '../lib/calendario';
    import { dataCurta, hojeInputData, mesAno } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import CalendarioMes from '../lib/CalendarioMes.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../lib/paginar';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { Table } from 'flowbite-svelte';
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
    // A modalidade de horário é herdada das agendas selecionadas: a programação
    // não escolhe a sua (AGENTS.md §16). Agendas com modalidades diferentes não
    // podem ser gravadas juntas, porque cada uma tem a sua programação.
    let modalidadesDasAgendas = $derived.by(() => {
        const ids = new Set<number>();
        for (const agenda of agendas) {
            if (!agendaids.includes(agenda.id)) continue;
            const id = Number(agenda.modalidadeid ?? 0);
            if (id > 0) ids.add(id);
        }
        return [...ids];
    });
    let agendasSemModalidade = $derived(agendas
        .filter((agenda) => agendaids.includes(agenda.id) && Number(agenda.modalidadeid ?? 0) <= 0)
        .map((agenda) => agenda.title || agenda.name));
    let modalidadeid = $derived(modalidadesDasAgendas.length === 1 ? modalidadesDasAgendas[0] : 0);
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

    // A programação da agenda escolhida: carregada para edição dos dias/eventos.
    let carregandoProgramacao = $state(false);
    let requisicaoProgramacao = 0;

    /** Evento da matriz: o que a célula desenha (unidades, docentes e subturmas). */
    interface EventoMatriz {
        id: number;
        name: string;
        starttime: string;
        endtime: string;
        unidades: string[];
        docentes: string[];
        subturmas: string[];
        projetonome: string;
        /** Unidades do evento, cada uma com a sua cor (chave da paleta; vazio = sem cor). */
        unidadesinfo: { id: number; nome: string; cor: string }[];
        /** Posição do encontro na unidade didática da agenda (0 = sem numeração). */
        ordem: number;
        /** Total de encontros daquela unidade didática na agenda. */
        total: number;
    }

    /** Coluna da matriz: um tempo cadastrado na modalidade de horário. */
    interface SlotMatriz {
        id: number;
        name: string;
        starttime: string;
        endtime: string;
    }

    /** Linha da matriz: uma agenda cuja programação usa a modalidade. */
    interface LinhaMatriz {
        agendaid: number;
        agendanome: string;
        /** Curso acadêmico da agenda (filtro da lista de agendas). */
        cursoid: number;
        cursonome: string;
        /** Eventos do dia com horário fora dos tempos da modalidade (avulsos). */
        avulsos: number;
        celulas: { slot: number; eventos: EventoMatriz[] }[];
    }

    /** Resposta de `programacao_matriz`: a leitura do dia pela modalidade. */
    interface MatrizProgramacao {
        data: string;
        dataformatada: string;
        modalidadeid: number;
        modalidadenome: string;
        slots: SlotMatriz[];
        linhas: LinhaMatriz[];
    }

    // Matriz agenda × evento: leitura pela modalidade de horário **herdada da
    // agenda** — a tela não escolhe outra. O evento avulso (horário fora dos
    // tempos da modalidade) continua gravado na programação e não entra na matriz.
    let matrizData = $state(hojeInputData());
    let matriz = $state<MatrizProgramacao | null>(null);
    let carregandoMatriz = $state(false);
    let erroMatriz = $state('');

    // Lista plana do dia, na ordem do modal de eventos (horário, agenda e nome):
    // é a mesma leitura que o modal com Editar/Excluir mostra em cada evento.
    let eventosDaMatriz = $derived.by(() => {
        if (!matriz) return [];
        const lista: { evento: EventoMatriz; agenda: string }[] = [];
        for (const linha of matriz.linhas) {
            for (const celula of linha.celulas) {
                for (const evento of celula.eventos) {
                    lista.push({ evento, agenda: linha.agendanome });
                }
            }
        }
        return lista.sort((a, b) => a.evento.starttime.localeCompare(b.evento.starttime)
            || a.agenda.localeCompare(b.agenda)
            || a.evento.name.localeCompare(b.evento.name));
    });

    // A matriz pertence à modalidade herdada: trocar a agenda (ou a modalidade
    // dela) descarta a matriz já gerada, senão a tela mostraria os tempos de
    // uma modalidade que não é mais a da agenda.
    $effect(() => {
        void modalidadeid;
        matriz = null;
        erroMatriz = '';
    });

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
    let dialogoMatriz: HTMLDialogElement | undefined = $state();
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
    );        /**
     * Carrega a matriz agenda × evento da modalidade herdada pela agenda, no dia escolhido.
     *
     * Só leitura: nada é gravado. As linhas são as agendas cuja programação usa a
     * modalidade e as colunas, os tempos dela. Sem modalidade única nas agendas
     * selecionadas a matriz não é gerada, como na criação dos eventos do dia.
     */
    async function carregarMatriz(): Promise<void> {
        erroMatriz = '';
        matriz = null;
        if (modalidadeid <= 0) {
            erroMatriz = agendasSemModalidade.length > 0
                ? 'Defina a modalidade de horário da agenda antes de gerar a matriz.'
                : 'As agendas selecionadas precisam da mesma modalidade de horário.';
            return;
        }
        carregandoMatriz = true;
        const resposta = await operationApi<MatrizProgramacao>(
            config.apiUrl,
            config.sesskey,
            'programacao_matriz',
            { modalidadeid, data: matrizData },
        );
        carregandoMatriz = false;
        if (!resposta.ok) {
            erroMatriz = resposta.error;
            return;
        }
        matriz = resposta;
    }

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
        // A modalidade vem da agenda selecionada; é a fonte da verdade da carga.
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

    /**
     * Cria no dia aberto os eventos da modalidade herdada pela agenda.
     *
     * Os tempos vêm da modalidade da agenda; evento idêntico (nome e horário)
     * não é duplicado. O evento nasce sem unidade/curso e pode ser editado.
     */
    function criarEventosDoDia(): void {
        aviso = '';
        erro = '';
        if (!diaDetalhe) return;
        if (!modalidadeEscolhido) {
            erro = 'A agenda precisa de uma modalidade de horário antes de criar os eventos.';
            return;
        }
        if (modalidadeEscolhido.eventos.length === 0) {
            erro = 'A modalidade de horário da agenda não tem eventos cadastrados.';
            return;
        }
        const data = diaDetalhe.data;
        dias = dias.map((dia) => {
            if (dia.data !== data) return dia;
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
        aviso = `Eventos da modalidade criados em ${dataCurta(data)}.`;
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
     * Coloca no rascunho o dia da matriz para a agenda da linha.
     *
     * A matriz é uma leitura da programação gravada: para editar ou criar, o dia
     * precisa estar no rascunho, que é a união das agendas selecionadas. Se a
     * agenda da linha não está selecionada, a seleção passa a ser ela (o que não
     * foi salvo nas outras agendas é descartado) e o curso do filtro acompanha,
     * para a agenda continuar aparecendo na lista; o dia desmarcado no calendário
     * volta ao rascunho com os eventos guardados. Devolve a data preparada, ou 0
     * quando o dia não pôde ser aberto.
     */
    async function prepararDiaDaMatriz(linha: LinhaMatriz): Promise<number> {
        if (!matriz) return 0;
        const data = chaveDoDia(matriz.data);
        if (data <= 0) return 0;
        if (!agendaids.includes(linha.agendaid)) {
            cursoFiltro = linha.cursoid > 0 ? linha.cursoid : -1;
            agendaids = [linha.agendaid];
            await tick();
            await carregarProgramacaoAgenda();
            aviso = `Agenda ${linha.agendanome} selecionada para edição.`;
        } else if (!dias.some((dia) => dia.data === data)) {
            alternarDia(data);
        }
        if (!dias.some((dia) => dia.data === data)) {
            erro = 'O dia da matriz não está no rascunho desta agenda. Gere a matriz de novo e tente outra vez.';
            return 0;
        }
        return data;
    }

    /**
     * Abre no modal do evento o card da matriz.
     *
     * O modal é preenchido pelo evento do rascunho — o casamento é por nome e
     * horário, que é o mesmo critério da união e da matriz.
     */
    async function abrirEventoDaMatriz(linha: LinhaMatriz, evento: EventoMatriz): Promise<void> {
        erro = '';
        aviso = '';
        const data = await prepararDiaDaMatriz(linha);
        if (data <= 0) return;
        const dia = dias.find((item) => item.data === data);
        const indice = dia
            ? dia.eventos.findIndex((item) => item.name === evento.name
                && item.starttime === evento.starttime && item.endtime === evento.endtime)
            : -1;
        if (!dia || indice < 0) {
            erro = 'O evento não está no rascunho desta agenda. Gere a matriz de novo e tente outra vez.';
            return;
        }
        await abrirDia(data);
        await abrirEvento(indice);
    }

    /**
     * Contraste do texto sobre a cor da unidade.
     *
     * A paleta é do tema (`--gs-cor-*`) e pode mudar sem tocar na tela: a cor é
     * lida do CSS computado e a fonte escolhe o token claro ou o escuro, em vez
     * de um hex fixo no componente (§6). O cache evita reler o tema por card.
     */
    const coresFonte = new Map<string, string>();
    function corDaFonte(chave: string): string {
        if (chave === '') return 'inherit';
        const emcache = coresFonte.get(chave);
        if (emcache) return emcache;
        const bruto = getComputedStyle(document.documentElement)
            .getPropertyValue(`--gs-cor-${chave}`).trim().replace('#', '');
        const hex = bruto.length === 3
            ? bruto.split('').map((digito) => digito + digito).join('')
            : bruto;
        const numero = Number.parseInt(hex, 16);
        const luminancia = Number.isNaN(numero)
            ? 0
            : (0.299 * ((numero >> 16) & 255)
                + 0.587 * ((numero >> 8) & 255)
                + 0.114 * (numero & 255)) / 255;
        const cor = luminancia > 0.55 ? 'var(--sys-texto)' : 'var(--color-primary-content)';
        coresFonte.set(chave, cor);
        return cor;
    }

    /**
     * Abre os detalhes da matriz em modo somente leitura.
     *
     * A leitura vem do próprio `matriz`, e não do rascunho do calendário: a
     * matriz mostra todas as agendas da modalidade, inclusive as que não estão
     * selecionadas para edição.
     */
    function abrirDetalheMatriz(): void {
        if (!matriz) return;
        if (dialogoMatriz && !dialogoMatriz.open) {
            dialogoMatriz.showModal();
        }
    }

    function fecharDetalheMatriz(): void {
        if (dialogoMatriz?.open) {
            dialogoMatriz.close();
        }
    }

    /**
     * Cria um evento avulso a partir da matriz.
     *
     * A matriz é uma leitura da programação gravada: o evento entra no rascunho
     * das agendas selecionadas para edição, no dia da matriz, e só é gravado com
     * o **Salvar** da programação. Um único botão na barra evita o "+" em cada
     * cruzamento agenda × tempo.
     */
    async function criarEventoDaMatriz(): Promise<void> {
        erro = '';
        aviso = '';
        erroMatriz = '';
        if (!matriz) return;
        const data = chaveDoDia(matriz.data);
        if (data <= 0) return;
        if (agendaids.length === 0) {
            erroMatriz = 'Selecione ao menos uma agenda no calendário antes de criar um evento.';
            return;
        }
        if (!dias.some((dia) => dia.data === data)) {
            alternarDia(data);
        }
        await abrirDia(data);
        await abrirEvento(null);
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
            erro = agendasSemModalidade.length > 0
                ? 'Defina a modalidade de horário da agenda antes de montar a programação.'
                : 'As agendas selecionadas precisam da mesma modalidade de horário.';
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
        // A matriz é leitura da programação gravada: com ela aberta, reflete o
        // que acabou de ser salvo (inclusive o evento criado pelo cruzamento).
        if (matriz) {
            await carregarMatriz();
        }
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

    {#if registro}
        <!-- A programação gravada abre para edição no mesmo calendário do Novo:
             a faixa vermelha avisa que o Salvar substitui os dias e eventos. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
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
            <!-- Matriz agenda × evento: as colunas são os tempos da modalidade de
                 horário e as linhas, as agendas cuja programação usa essa modalidade.
                 O evento avulso (horário fora dos tempos) continua gravado na
                 programação e não entra na matriz. -->
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Matriz agenda × evento
                </legend>
                <p class="sys-muted">
                    A matriz usa a modalidade de horário herdada da agenda, no dia escolhido: cada
                    linha é uma agenda que usa essa modalidade e cada coluna, um tempo dela. Os
                    eventos com horário fora dos tempos da modalidade não entram na matriz.
                </p>

                <div class="gs-matriz-filtros">
                    <div>
                        <span class="sys-label">Modalidade de horário (herdada da agenda)</span>
                        <p class="gs-matriz-modalidade">
                            <strong>{modalidadeEscolhido?.title || 'Nenhuma'}</strong>
                        </p>
                    </div>
                    <div>
                        <label class="sys-label" for="gs-matriz-data">Dia</label>
                        <input id="gs-matriz-data" class="sys-campo" type="date" bind:value={matrizData} />
                    </div>
                    <button type="button" class="sys-botao sys-botao-contorno"
                        disabled={carregandoMatriz || modalidadeid <= 0}
                        aria-busy={carregandoMatriz} onclick={() => void carregarMatriz()}>
                        Gerar matriz
                    </button>
                    <button type="button" class="sys-botao sys-botao-contorno"
                        disabled={!matriz || carregandoMatriz}
                        onclick={abrirDetalheMatriz}>
                        Detalhes
                    </button>
                    <button type="button" class="sys-botao sys-botao-primario"
                        disabled={carregandoMatriz || !matriz || modalidadeid <= 0}
                        onclick={() => void criarEventoDaMatriz()}>
                        Novo evento
                    </button>
                </div>

                {#if erroMatriz}
                    <Alerta tom="erro" papel="alert">{erroMatriz}</Alerta>
                {/if}

                {#if carregandoMatriz}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando a matriz…</p>
                {:else if matriz}
                    {#if matriz.slots.length === 0}
                        <p class="sys-vazio">A modalidade escolhida não tem tempos cadastrados.</p>
                    {:else if matriz.linhas.length === 0}
                        <p class="sys-vazio">Nenhuma agenda usa esta modalidade de horário.</p>
                    {:else}
                        <div class="gs-matriz-rolagem">
                            <Table hoverable={true} striped={true} border={false}
                                class="sys-tabela gs-matriz-tabela"
                                aria-label={`Matriz de ${matriz.modalidadenome} em ${matriz.dataformatada}`}>
                                <thead>
                                    <tr>
                                        <th scope="col">Agenda</th>
                                        {#each matriz.slots as slot (slot.id)}
                                            <th scope="col">
                                                {slot.name}
                                                <span class="sys-muted">{slot.starttime}–{slot.endtime}</span>
                                            </th>
                                        {/each}
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each matriz.linhas as linha (linha.agendaid)}
                                        <tr>
                                            <th scope="row" class="gs-matriz-agenda">
                                                <strong>{linha.agendanome}</strong>
                                                {#if linha.cursonome}
                                                    <span class="sys-muted">{linha.cursonome}</span>
                                                {/if}
                                                {#if linha.avulsos > 0}
                                                    <span class="sys-muted">
                                                        {linha.avulsos} evento(s) fora da modalidade
                                                    </span>
                                                {/if}
                                            </th>
                                            {#each linha.celulas as celula (celula.slot)}
                                                <td>
                                                    {#each celula.eventos as evento (evento.id)}
                                                        {@const unica = evento.unidadesinfo.length === 1
                                                            ? evento.unidadesinfo[0]
                                                            : null}
                                                        <button type="button" class="gs-matriz-card"
                                                            class:gs-matriz-card-cor={unica !== null && unica.cor !== ''}
                                                            style={unica !== null && unica.cor !== ''
                                                                ? `--gs-cor-unidade: var(--gs-cor-${unica.cor}); --gs-cor-fonte: ${corDaFonte(unica.cor)}`
                                                                : undefined}
                                                            title={`Abrir o evento ${evento.name} para edição`}
                                                            onclick={() => void abrirEventoDaMatriz(linha, evento)}>
                                                            {#if unica}
                                                                <strong>{unica.nome || evento.name}</strong>
                                                            {:else if evento.unidadesinfo.length > 1}
                                                                <span class="gs-matriz-unidades">
                                                                    {#each evento.unidadesinfo as unidade (unidade.id)}
                                                                        <span class="gs-matriz-unidade"
                                                                            class:gs-matriz-unidade-cor={unidade.cor !== ''}
                                                                            style={unidade.cor !== ''
                                                                                ? `--gs-cor-unidade: var(--gs-cor-${unidade.cor}); --gs-cor-fonte: ${corDaFonte(unidade.cor)}`
                                                                                : undefined}>
                                                                            {unidade.nome || `#${unidade.id}`}
                                                                        </span>
                                                                    {/each}
                                                                </span>
                                                            {:else}
                                                                <strong>{evento.name}</strong>
                                                            {/if}
                                                            {#if evento.ordem > 0}
                                                                <span class="gs-matriz-numero">Encontro {evento.ordem}/{evento.total}</span>
                                                            {/if}
                                                            {#if evento.docentes.length > 0}
                                                                <span class="sys-muted">{evento.docentes.join(', ')}</span>
                                                            {/if}
                                                            {#if evento.subturmas.length > 0}
                                                                <span class="sys-muted">
                                                                    Subturmas: {evento.subturmas.join(', ')}
                                                                </span>
                                                            {/if}
                                                        </button>
                                                    {/each}
                                                </td>
                                            {/each}
                                        </tr>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    {/if}
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Dias e eventos
                </legend>
            <p class="sys-muted">
                Os eventos já gravados nas agendas selecionadas estão carregados abaixo e podem ser
                editados; salvar grava o mesmo rascunho em todas elas.
            </p>

            {#if modalidadeEscolhido}
                <p class="sys-muted gs-dia-modalidade">
                    Modalidade de horário da agenda: <strong>{modalidadeEscolhido.title}</strong>
                    ({modalidadeEscolhido.eventos.length} evento(s)). Use o dia no calendário para criar os
                    eventos dele.
                </p>
            {:else if agendasSemModalidade.length > 0}
                <Alerta tom="aviso" papel="status">
                    {agendasSemModalidade.join(', ')} sem modalidade de horário. Edite a agenda para escolher uma.
                </Alerta>
            {:else if modalidadesDasAgendas.length > 1}
                <Alerta tom="aviso" papel="status">
                    As agendas selecionadas têm modalidades de horário diferentes. Escolha agendas da mesma modalidade.
                </Alerta>
            {/if}

            <!-- A contagem vale para o dia marcado e para o desmarcado (rascunho guardado). -->

            <CalendarioMes titulo="Dias da programação" rotulo={rotuloMes} {celulas} aoAnterior={mesAnterior}
                aoSeguinte={mesSeguinte} aoDia={alternarDia} rotuloDia={rotuloDiaProgramacao}
                selecionado={(data: number) => selecionados.includes(data)}
                contagem={(data: number) => totalEventosDoDia(data)} />

            <p class="gs-calendario-legenda sys-muted">
                Clique em um dia para selecioná-lo; use Detalhes para abrir os eventos e incluir novos.
            </p>

            <p class="sys-muted">{dias.length} dia(s) selecionado(s).</p>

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
            <button type="button" class="sys-botao sys-botao-contorno"
                disabled={!modalidadeEscolhido || modalidadeEscolhido.eventos.length === 0}
                onclick={criarEventosDoDia}>
                Criar os eventos da modalidade neste dia
            </button>
            <button type="button" class="sys-botao sys-botao-primario" onclick={() => abrirEvento(null)}>
                Novo evento
            </button>
        </div>
    </div>
</dialog>

<dialog bind:this={dialogoMatriz} class="sys-caixa-dialogo gs-modal-largo" aria-labelledby="gs-matriz-detalhe-titulo"
    oncancel={(evento) => { evento.preventDefault(); fecharDetalheMatriz(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-matriz-detalhe-titulo">Detalhes da matriz</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fecharDetalheMatriz}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">
        {#if !matriz}
            <p class="sys-vazio">Gere a matriz para ver os detalhes.</p>
        {:else}
            <p class="sys-muted">
                <strong>{matriz.modalidadenome}</strong> · {matriz.dataformatada}
            </p>
            {#if eventosDaMatriz.length === 0}
                <p class="sys-vazio">Nenhum evento da programação neste dia.</p>
            {:else}
                <ul class="gs-eventos-dia">
                    {#each eventosDaMatriz as { evento, agenda } (agenda + '-' + evento.id)}
                        <li class="gs-evento-dia">
                            <div class="gs-evento-dia-info">
                                <strong>{evento.name}</strong>
                                <span class="sys-muted">{evento.starttime}–{evento.endtime}</span>
                                <span class="gs-evento-unidades">
                                    {evento.unidades.length > 0
                                        ? evento.unidades.join(', ')
                                        : 'Sem unidade didática'}
                                </span>
                                {#if evento.docentes.length > 0}
                                    <span class="gs-evento-unidades">
                                        Docentes: {evento.docentes.join(', ')}
                                    </span>
                                {/if}
                                <span class="gs-evento-unidades">Agenda: {agenda}</span>
                                {#if evento.projetonome}
                                    <span class="gs-evento-unidades">
                                        {evento.projetonome} ·
                                        {evento.subturmas.length > 0
                                            ? `subturmas: ${evento.subturmas.join(', ')}`
                                            : 'sem subturma mantida'}
                                    </span>
                                {/if}
                            </div>
                        </li>
                    {/each}
                </ul>
            {/if}
        {/if}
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
    /* Matriz agenda × evento: a grade rola na horizontal (uma coluna por tempo da
       modalidade) e cada célula recebe um card por evento do dia. */
    .gs-matriz-filtros {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 0.6rem;
        margin-bottom: 0.4rem;
    }
    .gs-matriz-filtros > div {
        display: grid;
        gap: 0.25rem;
        min-width: 12rem;
    }
    /* Modalidade herdada da agenda: leitura, sem seletor próprio. */
    .gs-matriz-modalidade {
        margin: 0;
        font-size: 0.9rem;
    }
    .gs-matriz-rolagem {
        overflow-x: auto;
    }
    /* A tabela é o componente `Table` do Flowbite: a classe extra chega ao
       elemento dele, então o seletor precisa ser global (§6). */
    :global(.gs-matriz-tabela) {
        min-width: 48rem;
    }
    :global(.gs-matriz-tabela th),
    :global(.gs-matriz-tabela td) {
        vertical-align: top;
    }
    .gs-matriz-agenda {
        display: grid;
        gap: 0.15rem;
        text-align: left;
    }
    /* Card do evento: é o botão que abre a edição no modal. A cor da unidade vem
       do cadastro como chave da paleta — a tela só aplica a variável do tema (§6). */
    .gs-matriz-card {
        display: grid;
        gap: 0.15rem;
        width: 100%;
        padding: 0.4rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: inherit;
        font: inherit;
        font-size: 0.85rem;
        text-align: left;
        cursor: pointer;
    }
    .gs-matriz-card:hover,
    .gs-matriz-card:focus-visible {
        border-color: var(--sys-acento);
    }
    .gs-matriz-card-cor {
        background: var(--gs-cor-unidade);
        border-color: transparent;
        color: var(--gs-cor-fonte, var(--color-primary-content));
    }
    /* Evento com mais de uma unidade (dados anteriores ao modal de unidade única):
       cada unidade é uma faixa com a sua cor e a fonte ajustada ao contraste. */
    .gs-matriz-unidades {
        display: grid;
        gap: 0.15rem;
    }
    .gs-matriz-unidade {
        display: block;
        padding: 0.05rem 0.3rem;
        border-radius: calc(var(--sys-raio) / 2);
        background: var(--sys-fundo-subtil);
        color: var(--sys-texto);
        font-weight: 600;
    }
    .gs-matriz-unidade-cor {
        background: var(--gs-cor-unidade);
        color: var(--gs-cor-fonte, var(--color-primary-content));
    }
    /* Sobre a cor da unidade o texto de apoio herda a cor: o cinza do .sys-muted
       ficaria ilegível no card colorido. */
    .gs-matriz-card-cor .sys-muted {
        color: inherit;
        opacity: 0.85;
    }
    .gs-matriz-numero {
        font-size: 0.75rem;
        font-weight: 600;
    }
    .gs-dia-modalidade {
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
</style>
