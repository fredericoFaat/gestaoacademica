<script lang="ts">
    import PainelServico from './PainelServico.svelte';
    import { onMount, tick, untrack } from 'svelte';

    import { operationApi } from '../lib/api';
    import { chaveDoDia, isoDoDia } from '../lib/calendario';
    import { dataCurta, hojeInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ModalDia from './programacao/ModalDia.svelte';
    import ModalEvento from './programacao/ModalEvento.svelte';
    import CartaoMatriz from './programacao/CartaoMatriz.svelte';
    import AvisoSemPlano from './programacao/AvisoSemPlano.svelte';
    import MatrizSemana from './programacao/MatrizSemana.svelte';
    import {
        diasDaAgenda,
        eventoPertenceAAgenda,
        excluirEventoDaProgramacao,
        salvarEventoDaMatriz,
        salvarProgramacao,
        subturmasNaAgenda,
    } from './programacao/gravacao';
    import { resumoDaLinha, resumoDosDias, textoResumo, type ResumoEventos } from './programacao/matriz';
    import type {
        DiaRascunho,
        EventoMatriz,
        EventoRascunho,
        LinhaMatriz,
        MatrizProgramacao,
        SobreposicaoEvento,
    } from './programacao/tipos';
    import { paginar, totalPaginas } from '../lib/paginar';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { CalendarWeekOutline, ChevronDownOutline, PlusOutline } from 'flowbite-svelte-icons';
    import BarraProgramacao from './programacao/BarraProgramacao.svelte';
    import CampoFiltro from './programacao/CampoFiltro.svelte';
    import FaixaMatriz from './programacao/FaixaMatriz.svelte';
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



    /** Sobreposição encontrada no mesmo dia, com o intervalo e as agendas envolvidas. */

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

    // Agenda do evento aberto: a seleção de subturmas do modal é a herdada por
    // ela (o curso da agenda → turma → subturmas escolhidas no cadastro).
    let agendaDoEvento = $state(0);
    let agendaDoEventoDados = $derived(
        agendas.find((agenda) => agenda.id === agendaDoEvento) ?? null,
    );

    /**
     * Subturmas oferecidas no modal do evento.
     *
     * A agenda já escolheu as subturmas herdadas do curso dela: o evento só
     * oferece essas. Agenda sem seleção (cadastro antigo) mantém a herança do
     * projeto do curso do evento, para a edição continuar funcionando.
     */
    let subturmasDoEvento = $derived.by(() => {
        const subturmaids = agendaDoEventoDados?.subturmaids ?? [];
        if (subturmaids.length > 0) {
            const titulos = agendaDoEventoDados?.subturmas ?? [];
            return subturmaids.map((id, indice) => ({ id, title: titulos[indice] ?? `#${id}` }));
        }
        return subturmasDoProjeto;
    });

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
    let confirmar = $state(false);

    // A programação da agenda escolhida: carregada para edição dos dias/eventos.
    let carregandoProgramacao = $state(false);
    let requisicaoProgramacao = 0;

    /** Evento da matriz: o que a célula desenha (unidades, docentes e subturmas). */

    /** Coluna da matriz: um tempo cadastrado na modalidade de horário. */

    /** Linha da matriz: uma agenda cuja programação usa a modalidade. */

    /** Resposta de `programacao_matriz`: a leitura do dia pela modalidade. */

    // Matriz agenda × evento: leitura pela modalidade de horário **herdada da
    // agenda** — a tela não escolhe outra. O evento avulso (horário fora dos
    // tempos da modalidade) continua gravado na programação e não entra na matriz.
    let matrizData = $state(hojeInputData());
    let matriz = $state<MatrizProgramacao | null>(null);
    // Muda depois de cada gravação (relida da matriz): as matrizes da semana
    // relêem junto. Trocar o dia na mesma semana não relê a semana.
    let versaoSemana = $state(0);
    let carregandoMatriz = $state(false);
    let erroMatriz = $state('');
    // Descarta a resposta atrasada de uma leitura da matriz já trocada.
    let requisicaoMatriz = 0;
    // Texto da confirmação quando a replicação partiu da matriz: o botão
    // persiste os eventos, então a gravação também passa pelo §9.
    let replicacaoMatriz = $state('');
    // Dias marcados na semana da matriz para replicar a modalidade (`aaaa-mm-dd`);
    // sem marcação, vale o dia escolhido no campo Dia.
    let diasMarcados = $state<string[]>([]);
    // Filtro de texto da matriz da semana e os totais dela (indicadores do topo).
    let filtroProgramacao = $state('');
    let resumoSemana = $state<ResumoEventos>({ eventos: 0, avulsos: 0, unidades: 0 });
    /** Rascunho anterior à replicação da matriz: o Cancelar devolve este estado. */
    let replicacaoPendente: DiaRascunho[] | null = $state(null);
    // Evento aberto pelo card da matriz esperando a confirmação de exclusão.
    let excluirEventoMatriz = $state<{ data: number; id: number; nome: string } | null>(null);

    // Evento aberto pelo card da matriz: guarda a agenda (a da linha) e o id do
    // evento para o **Salvar evento** gravar só ele, sem tocar no rascunho das
    // outras agendas.
    let eventoDaMatriz = $state<{ agendaid: number; data: number; id: number } | null>(null);
    // Evento esperando a confirmação de gravação (§9) pelo caminho da matriz.
    let eventoUnico = $state<{ agendaid: number; data: number; id: number; evento: EventoRascunho } | null>(null);

    /**
     * Dia escolhido no título do card da matriz.
     *
     * Vem da leitura (`dataformatada`) quando ela já chegou; antes disso o
     * componente usa o próprio campo Dia.
     */
    let rotuloDiaMatriz = $derived(matriz?.dataformatada ?? '');


    /**
     * Resumo do dia no cabeçalho do modal: eventos, avulsos (horário fora dos
     * tempos da modalidade) e unidades didáticas distintas — a mesma leitura do
     * título da matriz, agora sobre o rascunho do dia aberto.
     */
    /**
     * Cronograma de aprendizagem de cada evento **gravado** do dia, pelo id.
     *
     * O detalhe do dia repete o aviso do card da matriz (`planomotivo` de
     * `programacao::matriz()`). Evento criado só no rascunho ainda não tem id — e
     * portanto não tem plano — e fica sem aviso.
     */
    let planosDaMatriz = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const linha of matriz?.linhas ?? []) {
            const eventos = [
                ...linha.celulas.flatMap((celula) => celula.eventos),
                ...(linha.avulsos ?? []),
            ];
            for (const evento of eventos) {
                if (evento.planomotivo) {
                    mapa.set(evento.id, evento.planomotivo);
                }
            }
        }
        return mapa;
    });

    // `$derived.by`: o dia e a modalidade são declarados mais abaixo no script.
    let textoResumoDiaDetalhe = $derived.by(() => (diaDetalhe
        ? textoResumo(resumoDosDias([diaDetalhe], modalidadeEscolhido?.eventos ?? []))
        : ''));

    /**
     * Resumo do que o **Salvar** vai gravar: dias do rascunho, eventos, unidades
     * didáticas distintas e eventos fora dos tempos da modalidade.
     */
    let resumoRascunho = $derived.by(() => resumoDosDias(dias, modalidadeEscolhido?.eventos ?? []));

    // A matriz mostra só as agendas selecionadas para edição: o serviço devolve
    // todas as agendas da modalidade e o recorte é da tela.
    let linhasMatriz = $derived((matriz?.linhas ?? [])
        .filter((linha) => agendaids.includes(linha.agendaid)));


    // A matriz pertence à modalidade herdada: trocar a agenda (ou a modalidade
    // dela) descarta a matriz já gerada, senão a tela mostraria os tempos de
    // uma modalidade que não é mais a da agenda.
    $effect(() => {
        void modalidadeid;
        matriz = null;
        erroMatriz = '';
    });

    // A matriz é gerada sozinha: escolher o dia (no campo ou no calendário) ou
    // trocar a modalidade herdada recarrega a leitura, sem botão de gerar.
    // `untrack` evita que as leituras de agendas/modalidades dentro de
    // `carregarMatriz()` virem dependência do efeito.
    $effect(() => {
        const dia = matrizData;
        const modalidade = modalidadeid;
        if (modalidade <= 0 || dia === '') {
            return;
        }
        untrack(() => void carregarMatriz());
    });

    // Dia aberto no modal de detalhes e evento em edição no modal central.
    let diaAberto = $state<number | null>(null);
    /**
     * O dia foi aberto só como contexto do evento clicado na matriz: o modal do
     * evento lê o dia de `diaAberto`, mas o modal de detalhe do dia não aparece
     * (clicar no evento abre só o evento) e fecha junto com ele.
     */
    let diaPelaMatriz = $state(false);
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
    let paraExcluir = $state<{ dia: number; indice: number; nome: string } | null>(null);
    // Preenchimento padrão das subturmas herdadas: a lista de agendas/projetos
    // pode chegar depois de o modal abrir, então o efeito abaixo aplica o
    // padrão quando ela estiver pronta.
    let subturmasPadraoPendente = $state(false);
    // Eventos marcados no modal do dia esperando a confirmação de exclusão.
    let paraExcluirLote = $state<{ dia: number; indices: number[] } | null>(null);
    // Exclusão pontual em andamento: evita duas chamadas para o mesmo evento.
    let excluindo = $state(false);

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

    // A abertura do modal pode acontecer antes de a lista de subturmas da
    // agenda/projeto estar pronta. Quando isso ocorre, o padrão é aplicado uma
    // única vez assim que a lista chega; depois disso a escolha do usuário manda.
    $effect(() => {
        if (!subturmasPadraoPendente || eventoEmEdicao === undefined) {
            return;
        }
        if (subturmasDoEvento.length === 0) {
            return;
        }
        subturmasPadraoPendente = false;
        if (formEvento.subturmaids.length === 0) {
            formEvento = {
                ...formEvento,
                subturmaids: subturmasDoEvento.map((subturma) => subturma.id),
            };
        }
    });

    // Estudantes das subturmas marcadas no evento: o modal mostra quem participa do
    // encontro (o snapshot `userids` de cada subturma é resolvido no servidor).
    let usuariosSubturmas = $state<{ id: number; nome: string; email?: string }[]>([]);
    let carregandoUsuarios = $state(false);
    let requisicaoUsuarios = 0;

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
        const modalidade = modalidadeid;
        const dia = matrizData;
        if (modalidade <= 0) {
            // Invalida uma leitura em voo: a modalidade saiu da seleção.
            requisicaoMatriz++;
            erroMatriz = agendasSemModalidade.length > 0
                ? 'Defina a modalidade de horário da agenda antes de ler a matriz.'
                : 'As agendas selecionadas precisam da mesma modalidade de horário.';
            return;
        }
        // Trocar o dia em sequência descarta a resposta atrasada da leitura anterior.
        const pedido = ++requisicaoMatriz;
        carregandoMatriz = true;
        const resposta = await operationApi<MatrizProgramacao>(
            config.apiUrl,
            config.sesskey,
            'programacao_matriz',
            { modalidadeid: modalidade, data: dia },
        );
        if (pedido !== requisicaoMatriz) {
            return;
        }
        carregandoMatriz = false;
        if (!resposta.ok) {
            erroMatriz = resposta.error;
            return;
        }
        matriz = resposta;
    }

    /**
     * Relê a matriz quando ela está em uso.
     *
     * A matriz fica `null` enquanto uma leitura está em andamento; usar
     * `matriz` como condição fazia a gravação pular a recarga e a tela seguir
     * com o retrato anterior (ou com a resposta atrasada da leitura antiga).
     */
    async function recarregarMatriz(): Promise<void> {
        // Toda gravação passa por aqui: as matrizes da semana relêem também.
        versaoSemana++;
        if (modalidadeid > 0 && matrizData !== '') {
            await carregarMatriz();
        }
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
                    const eventoid = Number(evento.id ?? 0);
                    const repetido = eventos.find((item) => item.name === evento.name
                        && item.starttime === evento.starttime && item.endtime === evento.endtime);
                    if (repetido) {
                        // O mesmo evento veio de outra agenda: a linha guarda onde ele está.
                        repetido.agendas = [...(repetido.agendas ?? []), origem];
                        repetido.reprogramacoes = [...(repetido.reprogramacoes ?? []), ...(evento.reprogramacoes ?? [])];
                        // Cada agenda tem o seu id para o mesmo encontro: a
                        // exclusão pontual precisa remover todas as linhas.
                        if (eventoid > 0) {
                            const ids = repetido.ids ?? (repetido.id ? [repetido.id] : []);
                            if (!ids.includes(eventoid)) {
                                repetido.ids = [...ids, eventoid];
                            }
                        }
                        continue;
                    }
                    eventos.push({
                        id: eventoid,
                        ids: eventoid > 0 ? [eventoid] : [],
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
                        // Só leitura: a gravação da programação não envia este campo.
                        reprogramacoes: [...(evento.reprogramacoes ?? [])],
                    });
                }
                porData.set(dataDia, eventos);
            }
        }
        dias = [...porData.entries()]
            .map(([data, eventos]) => ({ data, eventos }))
            .sort((a, b) => a.data - b.data);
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
            id: evento.id,
            ids: [...(evento.ids ?? (evento.id ? [evento.id] : []))],
            name: evento.name,
            starttime: evento.starttime,
            endtime: evento.endtime,
            unidadeids: [...evento.unidadeids],
            cursoid: evento.cursoid,
            projetoid: evento.projetoid,
            subturmaids: [...evento.subturmaids],
            docenteids: [...evento.docenteids],
            docentes: [...(evento.docentes ?? [])],
            // A origem volta junto: sem ela o evento restaurado seria tratado
            // como novo e gravado em todas as agendas selecionadas.
            agendas: [...(evento.agendas ?? [])],
            reprogramacoes: [...(evento.reprogramacoes ?? [])],
        }));
        dias = [...dias, { data, eventos: guardados }].sort((a, b) => a.data - b.data);
        // O dia clicado no calendário passa a ser o dia da matriz: a leitura
        // mostra o mesmo encontro que está sendo marcado (e recarrega se já
        // estiver gerada).
        matrizData = isoDoDia(new Date(data * 1000));
    }

    /**
     * Cria no dia os tempos da modalidade herdada pela agenda.
     *
     * A comparação é por agenda: o mesmo tempo pode já existir em uma agenda
     * selecionada e faltar em outra, e só a que falta recebe o evento. Quando o
     * tempo já existe em alguma agenda, a agenda faltante é acrescentada à
     * origem dele, em vez de criar um segundo evento idêntico no dia. O evento
     * nasce sem unidade/curso e pode ser editado. Devolve quantas agendas
     * receberam eventos, para a tela dizer o que mudou.
     */
    function replicarModalidade(data: number): number {
        if (!modalidadeEscolhido) {
            return 0;
        }
        const selecionadas = [...new Set(agendaids)];
        if (selecionadas.length === 0) {
            return 0;
        }
        let replicados = 0;
        dias = dias.map((dia) => {
            if (dia.data !== data) return dia;
            const existentes = [...dia.eventos];
            for (const slot of modalidadeEscolhido.eventos) {
                const faltantes = selecionadas.filter((agendaid) => !existentes.some((item) =>
                    item.name === slot.name && item.starttime === slot.starttime
                    && item.endtime === slot.endtime
                    && eventoPertenceAAgenda(item, agendaid)));
                if (faltantes.length === 0) {
                    continue;
                }
                const base = existentes.findIndex((item) => item.name === slot.name
                    && item.starttime === slot.starttime && item.endtime === slot.endtime);
                if (base >= 0) {
                    // O tempo já existe em outra agenda: acrescentar a agenda
                    // faltante à origem dele mantém um único evento no dia.
                    const atual = existentes[base];
                    existentes[base] = {
                        ...atual,
                        agendas: [...new Set([...(atual.agendas ?? []), ...faltantes])],
                    };
                } else {
                    existentes.push({
                        name: slot.name,
                        starttime: slot.starttime,
                        endtime: slot.endtime,
                        unidadeids: [],
                        cursoid: 0,
                        projetoid: 0,
                        subturmaids: [],
                        docenteids: [],
                        agendas: faltantes,
                    });
                }
                replicados += faltantes.length;
            }
            return { ...dia, eventos: existentes };
        });
        return replicados;
    }

    /** Subturmas herdadas pela agenda ou, sem seleção nela, pelo projeto do curso. */
    function subturmasHerdadas(): number[] {
        const daAgenda = agendaDoEventoDados?.subturmaids ?? [];
        if (daAgenda.length > 0) {
            return [...daAgenda];
        }
        return subturmasDoProjeto.map((subturma) => subturma.id);
    }

    /** Replica os tempos da modalidade no dia aberto (botão do modal do dia). */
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
        // Sem o botão Salvar da programação, criar os tempos da modalidade
        // também precisa gravar na hora: o snapshot permite desfazer no Cancelar.
        replicacaoPendente = $state.snapshot(dias);
        const criados = replicarModalidade(data);
        if (criados === 0) {
            replicacaoPendente = null;
            aviso = `Os eventos da modalidade já estavam em ${dataCurta(data)}.`;
            return;
        }
        replicacaoMatriz = `${criados} evento(s) da modalidade criado(s) em ${dataCurta(data)}.`;
        eventoUnico = null;
        if (validarProgramacao()) {
            confirmar = true;
        } else {
            descartarReplicacaoPendente();
            replicacaoMatriz = '';
        }
    }

    async function abrirDia(data: number): Promise<void> {
        diaPelaMatriz = false;
        diaAberto = data;
        await tick();
    }

    function fecharDia(): void {
        diaAberto = null;
        diaPelaMatriz = false;
    }

    async function abrirEvento(indice: number | null): Promise<void> {
        if (!diaDetalhe) return;
        // O contexto do card da matriz é limpo ao fechar o modal (`fecharEvento`);
        // aqui só se lê a agenda de origem para a herança das subturmas.
        erro = '';
        if (indice === null) {
            formEvento = {
                id: 0,
                ids: [],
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
                id: evento.id,
                ids: [...(evento.ids ?? (evento.id ? [evento.id] : []))],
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
        // A agenda do evento define a herança das subturmas do modal (a agenda
        // da linha da matriz, a primeira agenda de origem do evento ou a agenda
        // selecionada, nessa ordem).
        agendaDoEvento = eventoDaMatriz?.agendaid
            ?? formEvento.agendas?.[0]
            ?? agendaids[0]
            ?? 0;
        // Subturmas herdadas pela agenda entram marcadas por padrão. Na edição,
        // a seleção gravada vale só no que a agenda herda (a mesma regra da
        // gravação, `subturmasNaAgenda()`): um evento sem subturma — ou só com
        // subturma de outra agenda, que o modal não mostra — recebe todas as
        // herdadas. A lista pode chegar depois da abertura; nesse caso
        // `subturmasPadraoPendente` aplica o padrão no efeito.
        const subturmasIniciais = subturmasHerdadas();
        // No evento novo o curso da agenda pode ter preenchido todas as subturmas
        // do projeto em `escolherCursoEvento()`; a agenda é mais específica e o
        // padrão dela prevalece.
        if (subturmasIniciais.length > 0) {
            formEvento = {
                ...formEvento,
                // Evento novo ou sem subturma: todas as herdadas; com seleção, só
                // o que a agenda herda (a de outra agenda some do modal).
                subturmaids: indice === null || formEvento.subturmaids.length === 0
                    ? subturmasIniciais
                    : subturmasNaAgenda(formEvento.subturmaids, subturmasIniciais),
            };
        }
        subturmasPadraoPendente = formEvento.subturmaids.length === 0
            && subturmasIniciais.length === 0;
        // O curso é reencontrado pela opção correspondente; o evento anterior ao
        // dropdown (sem curso) fica com a seleção vazia e mantém o projeto gravado.
        cursoEvento = cursosDoEvento.find((curso) => curso.id === formEvento.cursoid
            && (projetoEvento <= 0 || curso.projetoid === projetoEvento))?.chave ?? '';
        paginaEstudantes = 1;
        eventoEmEdicao = indice;
    }

    /**
     * Curso do evento: o projeto pedagógico é herdado dele.
     *
     * O projeto define as unidades didáticas, a turma e as subturmas: trocar de
     * curso refaz a seleção a partir das subturmas herdadas do projeto dele,
     * porque manter a anterior misturaria turmas de projetos diferentes.
     */
    function escolherCursoEvento(chave: string): void {
        // O curso escolhido já traz todas as subturmas herdadas do projeto.
        subturmasPadraoPendente = false;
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
        // A interação do usuário fecha o preenchimento padrão pendente.
        subturmasPadraoPendente = false;
        const atuais = new Set(formEvento.subturmaids);
        if (atuais.has(subturmaid)) {
            atuais.delete(subturmaid);
        } else {
            atuais.add(subturmaid);
        }
        // A ordem das herdadas é a da lista: o envio não depende dela, mas o
        // rascunho fica estável entre abrir e salvar.
        formEvento.subturmaids = subturmasDoEvento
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
        // Fechar sem salvar desfaz o contexto do card: o próximo Salvar volta a
        // ser o da programação.
        subturmasPadraoPendente = false;
        eventoDaMatriz = null;
        eventoEmEdicao = undefined;
        // Evento aberto pelo card da matriz: o dia era só contexto e sai junto.
        if (diaPelaMatriz) {
            fecharDia();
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
    async function prepararDiaDaMatriz(linha: LinhaMatriz, dataIso = ''): Promise<number> {
        // O card da semana informa o dia dele; sem isso, vale o dia da matriz.
        if (!dataIso && !matriz) return 0;
        const data = chaveDoDia(dataIso || matriz!.data);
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
            erro = 'O dia da matriz não está no rascunho desta agenda. Abra o dia no calendário e tente outra vez.';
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
    async function abrirEventoDaMatriz(linha: LinhaMatriz, evento: EventoMatriz, dataIso = ''): Promise<void> {
        erro = '';
        aviso = '';
        const data = await prepararDiaDaMatriz(linha, dataIso);
        if (data <= 0) return;
        const dia = dias.find((item) => item.data === data);
        const indice = dia
            ? dia.eventos.findIndex((item) => item.name === evento.name
                && item.starttime === evento.starttime && item.endtime === evento.endtime)
            : -1;
        if (!dia || indice < 0) {
            erro = 'O evento não está no rascunho desta agenda. Abra o dia no calendário e tente outra vez.';
            return;
        }
        // O contexto da matriz precisa existir antes de abrir o evento: o modal
        // usa a agenda da linha para herdar as subturmas por padrão.
        eventoDaMatriz = { agendaid: linha.agendaid, data, id: evento.id };
        agendaDoEvento = linha.agendaid;
        // Só o modal do evento: o dia fica como contexto, sem o modal de detalhe.
        diaPelaMatriz = true;
        diaAberto = data;
        await tick();
        await abrirEvento(indice);
    }

    /**
     * Abre o modal do **dia** a partir da matriz.
     *
     * O detalhe da matriz é o mesmo modal do dia do calendário (eventos,
     * Novo/Editar/Excluir e a replicação da modalidade), sem um segundo desenho
     * para a mesma leitura. O modal lê o rascunho das agendas selecionadas: a
     * linha escolhida é a primeira selecionada com eventos no dia (sem nenhuma
     * selecionada, a primeira da tabela, e a agenda dela passa a ser a
     * selecionada, como no **Novo evento** da matriz).
     */
    /**
     * Detalhes de um dia da semana: escolhe o dia, espera a leitura da matriz
     * dele (o efeito do dia relê) e abre o mesmo modal do dia.
     */
    async function detalhesDoDia(data: string): Promise<void> {
        if (matrizData !== data) {
            matrizData = data;
            await tick();
            const limite = Date.now() + 15000;
            while ((carregandoMatriz || !matriz) && !erroMatriz && Date.now() < limite) {
                await new Promise((resolver) => setTimeout(resolver, 60));
            }
        }
        await abrirDetalheDoDiaDaMatriz();
    }

    async function abrirDetalheDoDiaDaMatriz(): Promise<void> {
        erro = '';
        erroMatriz = '';
        if (!matriz || linhasMatriz.length === 0) return;
        const linha = linhasMatriz.find((item) => resumoDaLinha(item).eventos > 0) ?? linhasMatriz[0];
        const data = await prepararDiaDaMatriz(linha);
        if (data <= 0) return;
        await abrirDia(data);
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
        // O dia é o do campo Dia, como na replicação: a releitura da matriz é
        // assíncrona e, logo depois de trocar o campo, `matriz.data` ainda é o
        // dia anterior — o modal abria no dia errado.
        const data = chaveDoDia(matrizData);
        if (data <= 0) {
            erroMatriz = 'Escolha o dia no campo Dia antes de criar um evento.';
            return;
        }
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
     * Replica os eventos da modalidade de horário no dia da matriz e grava.
     *
     * A matriz é leitura da programação gravada: os eventos entram no rascunho
     * do dia e são persistidos na hora — com a confirmação de gravação (§9) —
     * pelo mesmo contrato do **Salvar** (`programacao_salvar`), que grava e faz a
     * tela reler a matriz já com os eventos replicados. O dia da matriz é marcado no
     * calendário quando ainda não estava no rascunho, como em
     * `prepararDiaDaMatriz()`.
     */
    /** Desfaz a replicação ainda não confirmada (eventos e dia criados só para ela). */
    function descartarReplicacaoPendente(): void {
        if (!replicacaoPendente) {
            return;
        }
        dias = replicacaoPendente;
        replicacaoPendente = null;
    }

    async function replicarModalidadeNaMatriz(): Promise<void> {
        erro = '';
        aviso = '';
        erroMatriz = '';
        if (salvando || !matriz) return;
        if (agendaids.length === 0) {
            erroMatriz = 'Selecione ao menos uma agenda no calendário antes de replicar os eventos.';
            return;
        }
        if (!modalidadeEscolhido || modalidadeEscolhido.eventos.length === 0) {
            erroMatriz = 'A modalidade de horário da agenda não tem tempos cadastrados.';
            return;
        }
        // Os dias da replicação: os marcados na semana da matriz ou, sem
        // marcação, o do campo Dia — não o da leitura da matriz, que é
        // assíncrona e podia ainda ser o dia anterior. A modalidade continua
        // sendo a herdada da agenda.
        const datas = (diasMarcados.length > 0 ? diasMarcados : [matrizData])
            .map(chaveDoDia)
            .filter((data) => data > 0);
        if (datas.length === 0) {
            erroMatriz = 'Escolha o dia no campo Dia (ou marque os dias na semana) antes de replicar os eventos.';
            return;
        }
        // A replicação altera o rascunho antes da confirmação: guarda o estado
        // anterior para o Cancelar (ou uma validação que falhe) remover os
        // eventos criados, em vez de deixá-los no dia para um Salvar posterior.
        replicacaoPendente = $state.snapshot(dias);
        let criados = 0;
        // `alternarDia()` leva a matriz para o dia que entra no rascunho: em
        // vários dias, o campo Dia volta para onde estava no fim.
        const diaDaMatriz = matrizData;
        for (const data of datas) {
            if (!dias.some((dia) => dia.data === data)) {
                alternarDia(data);
            }
            criados += replicarModalidade(data);
        }
        matrizData = diaDaMatriz;
        const rotuloDias = datas.length === 1
            ? dataCurta(datas[0])
            : `${datas.length} dias (${datas.map((data) => dataCurta(data).slice(0, 5)).join(', ')})`;
        if (criados === 0) {
            replicacaoPendente = null;
            aviso = `Os eventos da modalidade já estavam em ${rotuloDias}.`;
            return;
        }
        replicacaoMatriz = `${criados} evento(s) da modalidade replicado(s) em ${rotuloDias}.`;
        // Grava na hora: o botão existe para persistir os eventos no dia, não só
        // para deixá-los no rascunho.
        eventoUnico = null;
        if (validarProgramacao()) {
            confirmar = true;
        } else {
            descartarReplicacaoPendente();
            replicacaoMatriz = '';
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
            id: formEvento.id,
            ids: [...(formEvento.ids ?? (formEvento.id ? [formEvento.id] : []))],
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
        // Fecha o evento **e** o dia: salvar o evento não pode deixar o modal de
        // detalhes do dia aberto por cima (parecia que o Salvar abria os
        // detalhes). A gravação é confirmada no diálogo.
        const daMatriz = eventoDaMatriz;
        eventoDaMatriz = null;
        fecharEvento();
        fecharDia();
        if (daMatriz) {
            // Card da matriz: o Salvar grava **só** este evento, na agenda dele,
            // sem regravar o rascunho das outras agendas.
            eventoUnico = { agendaid: daMatriz.agendaid, data: daMatriz.data, id: daMatriz.id, evento };
            confirmar = true;
            return;
        }
        if (validarProgramacao()) {
            confirmar = true;
        }
    }

    /**
     * Exclui os eventos gravados pela API, um id por vez.
     *
     * A exclusão é pontual e não regrava os dias da agenda: o restante do
     * rascunho (outras edições ainda não salvas) continua intacto. Devolve os
     * ids que chegaram a ser excluídos para a tela retirar do rascunho.
     */
    async function excluirEventosGravados(eventos: EventoRascunho[]): Promise<{ ok: boolean; ids: number[] }> {
        const ids = [...new Set(eventos.flatMap((evento) => evento.ids
            ?? (evento.id && evento.id > 0 ? [evento.id] : [])))];
        if (ids.length === 0) {
            return { ok: true, ids: [] };
        }
        if (excluindo) {
            return { ok: false, ids: [] };
        }
        excluindo = true;
        const excluidos: number[] = [];
        try {
            for (const eventoid of ids) {
                const r = await excluirEventoDaProgramacao(config, eventoid);
                if (!r.ok) {
                    erro = r.error;
                    return { ok: false, ids: excluidos };
                }
                if (r.agendaid > 0 && r.versao > 0) {
                    // A exclusão avança a versão da agenda: o Salvar completo
                    // seguinte não pode ser recusado como desatualizado.
                    versoes.set(r.agendaid, r.versao);
                }
                excluidos.push(eventoid);
            }
            return { ok: true, ids: excluidos };
        } finally {
            excluindo = false;
        }
    }

    /**
     * Retira do rascunho os eventos excluídos no servidor.
     *
     * Evento que existia em mais de uma agenda continua no rascunho enquanto
     * restar algum id não excluído; evento que só existia no rascunho (sem id)
     * sai junto com a confirmação local.
     */
    function retirarEventosDoRascunho(data: number, indices: number[], excluidos: number[]): void {
        const removidos = new Set(excluidos);
        const alvos = new Set(indices);
        dias = dias.map((dia) => {
            if (dia.data !== data) {
                return dia;
            }
            const eventos = dia.eventos.flatMap((evento, indice) => {
                if (!alvos.has(indice)) {
                    return [evento];
                }
                const ids = evento.ids ?? (evento.id && evento.id > 0 ? [evento.id] : []);
                const agendas = evento.agendas ?? [];
                // `ids` e `agendas` são paralelos na carga: excluir o id de uma
                // agenda precisa tirar a agenda correspondente, senão o próximo
                // Salvar recriaria o evento nela.
                const restantes = ids
                    .map((id, posicao) => ({ id, agenda: agendas[posicao] }))
                    .filter((item) => !removidos.has(item.id));
                if (ids.length === 0 || restantes.length === 0) {
                    return [];
                }
                return [{
                    ...evento,
                    id: restantes[0].id,
                    ids: restantes.map((item) => item.id),
                    agendas: agendas.length > 0
                        ? restantes
                            .map((item) => item.agenda)
                            .filter((agenda): agenda is number => typeof agenda === 'number')
                        : agendas,
                }];
            });
            return { ...dia, eventos };
        });
    }

    /** Exclui o evento confirmado e relê a matriz, sem exigir o Salvar da programação. */
    async function confirmarExclusaoEvento(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo || excluindo) return;
        const dia = dias.find((item) => item.data === alvo.dia);
        const evento = dia?.eventos[alvo.indice];
        if (!evento) return;
        const resultado = await excluirEventosGravados([evento]);
        if (resultado.ok || resultado.ids.length > 0) {
            retirarEventosDoRascunho(alvo.dia, [alvo.indice], resultado.ids);
        }
        if (!resultado.ok) return;
        aoSalvo(resultado.ids.length > 0
            ? 'Evento excluído da programação.'
            : 'Evento removido do rascunho.');
        await recarregarMatriz();
    }

    /** Abre a confirmação para excluir os eventos marcados no modal do dia. */
    function excluirEventosSelecionados(indices: number[]): void {
        if (!diaDetalhe || indices.length === 0) {
            return;
        }
        paraExcluirLote = { dia: diaDetalhe.data, indices: [...indices] };
    }

    /** Abre a confirmação para excluir o evento aberto pelo card da matriz. */
    function pedirExclusaoEventoDaMatriz(): void {
        const alvo = eventoDaMatriz;
        if (!alvo) return;
        erro = '';
        excluirEventoMatriz = { data: alvo.data, id: alvo.id, nome: formEvento.name };
    }

    /**
     * Exclui o evento do card da matriz e relê a matriz na hora.
     *
     * A exclusão é só da linha daquela agenda: o mesmo encontro em outra agenda
     * selecionada continua no rascunho com o id que sobrou.
     */
    async function confirmarExclusaoEventoDaMatriz(): Promise<void> {
        const alvo = excluirEventoMatriz;
        excluirEventoMatriz = null;
        if (!alvo || excluindo || alvo.id <= 0) return;
        excluindo = true;
        const r = await excluirEventoDaProgramacao(config, alvo.id);
        excluindo = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (r.agendaid > 0 && r.versao > 0) {
            versoes.set(r.agendaid, r.versao);
        }
        const dia = dias.find((item) => item.data === alvo.data);
        const indice = dia
            ? dia.eventos.findIndex((evento) => (evento.ids
                ?? (evento.id && evento.id > 0 ? [evento.id] : [])).includes(alvo.id))
            : -1;
        if (indice >= 0) {
            retirarEventosDoRascunho(alvo.data, [indice], [alvo.id]);
        }
        fecharEvento();
        aoSalvo('Evento excluído da programação.');
        await recarregarMatriz();
    }

    /** Exclui os eventos marcados na hora e relê a matriz. */
    async function confirmarExclusaoEventos(): Promise<void> {
        const alvo = paraExcluirLote;
        paraExcluirLote = null;
        if (!alvo || excluindo) {
            return;
        }
        const dia = dias.find((item) => item.data === alvo.dia);
        if (!dia) return;
        const eventos = alvo.indices
            .map((indice) => dia.eventos[indice])
            .filter((evento): evento is EventoRascunho => !!evento);
        if (eventos.length === 0) return;
        const resultado = await excluirEventosGravados(eventos);
        if (resultado.ok || resultado.ids.length > 0) {
            retirarEventosDoRascunho(alvo.dia, alvo.indices, resultado.ids);
        }
        if (!resultado.ok) return;
        aoSalvo(resultado.ids.length > 0
            ? `${alvo.indices.length} evento(s) excluído(s) da programação.`
            : `${alvo.indices.length} evento(s) removido(s) do rascunho.`);
        await recarregarMatriz();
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
        // Sem dia no rascunho não há erro: as gravações pontuais só não têm o
        // que gravar (ver `salvar`).
        return true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        // Confirmação aceita: a replicação pendente é exatamente o que será gravado.
        replicacaoPendente = null;
        if (eventoUnico) {
            await gravarEvento();
            return;
        }
        if (dias.length === 0) {
            // A gravação substitui os dias da agenda: com o rascunho vazio não há
            // o que gravar (enviar lista vazia apagaria a programação).
            aviso = 'Nenhum dia no rascunho: nada para salvar.';
            return;
        }
        await gravarProgramacao();
    }

    /** Grava o rascunho nas agendas selecionadas e relê programação e matriz. */
    async function gravarProgramacao(): Promise<void> {
        if (salvando) return;
        salvando = true;
        erro = '';
        for (const agenda of agendaids) {
            const r = await salvarProgramacao(
                config, agenda,
                diasDaAgenda(dias, agenda, agendas.find((item) => item.id === agenda)?.subturmaids ?? []),
                versoes.get(agenda) ?? 0,
            );
            if (!r.ok) {
                salvando = false;
                erro = r.error;
                return;
            }
        }
        salvando = false;
        // Replicação gravada: as marcações dos dias cumpriram o papel.
        if (replicacaoMatriz !== '') {
            diasMarcados = [];
        }
        replicacaoMatriz = '';
        aoSalvo(agendaids.length > 1
            ? `Programação atualizada em ${agendaids.length} agendas.`
            : 'Programação da agenda atualizada.');
        await carregarProgramacaoAgenda();
        // A matriz é leitura da programação gravada: com ela aberta, reflete o
        // que acabou de ser salvo (inclusive o evento criado pelo cruzamento).
        await recarregarMatriz();
    }

    /**
     * Grava **só** o evento aberto pelo card da matriz, na agenda dele.
     *
     * O Salvar da programação regrava os dias de todas as agendas selecionadas;
     * o card da matriz não pode levar junto o que outra agenda tem no rascunho.
     * A gravação vai pelo `programacao_evento_salvar`, que toca só na linha do
     * evento, e depois a tela relê a programação (quando é a agenda selecionada)
     * e a matriz.
     */
    async function gravarEvento(): Promise<void> {
        const alvo = eventoUnico;
        eventoUnico = null;
        if (!alvo || salvando) return;
        salvando = true;
        erro = '';
        const r = await salvarEventoDaMatriz(
            config, alvo, alvo.evento, versoes.get(alvo.agendaid) ?? 0,
        );
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        replicacaoMatriz = '';
        aoSalvo('Evento salvo na agenda.');
        if (agendaids.includes(alvo.agendaid)) {
            await carregarProgramacaoAgenda();
        }
        await recarregarMatriz();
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
                cursos: { id: number; title: string; sigla: string }[]; agendaseditaveis?: number[] }>(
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
        // Quem não gere a programação (gestor/técnico acadêmico) só escolhe a
        // agenda que pode preencher: substituir programação gravada é ato de gestão.
        const editaveis = new Set((lista.agendaseditaveis ?? []).map(Number));
        agendas = config.podeGerirProgramacao === true
            ? lista.agendas
            : lista.agendas.filter((agenda) => editaveis.has(Number(agenda.id)));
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
    <!-- Moldura do formato de curso Moderno (PainelServico, gs-md-*): o título e o
         Voltar no cabeçalho azul-marinho; o calendário no corpo. -->
    <PainelServico idTitulo="gs-prog-cal-titulo">
    {#snippet icone()}<CalendarWeekOutline />{/snippet}
    {#snippet titulo()}Edição de programação{/snippet}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- A programação gravada abre para edição no mesmo calendário do Novo:
             a faixa vermelha avisa que o Salvar substitui os dias e eventos. -->
        <AvisoEdicao {registro} />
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

        <form class="gs-acesso-form gs-prog-form" aria-labelledby="gs-prog-cal-titulo"
            onsubmit={(evento) => evento.preventDefault()}>
            <!-- Barra do painel (desenho do `Painel de Programação.png`), a mesma da
                 lista de presença e do diário: curso, agendas, indicadores e o Novo evento. -->
            <BarraProgramacao id="gs-programacao" {cursoFiltro} cursos={cursosFiltro} aoCurso={filtrarAgendas}
                {opcoesAgendas} bind:agendaids resumo={resumoSemana}>
                {#snippet acao()}
                    <button type="button" class="sys-botao sys-botao-primario gs-prog-novo"
                        title={`Novo evento em ${dataCurta(chaveDoDia(matrizData))}`}
                        disabled={carregandoMatriz || !matriz || modalidadeid <= 0}
                        onclick={() => void criarEventoDaMatriz()}>
                        <PlusOutline /> Novo evento
                    </button>
                {/snippet}
            </BarraProgramacao>

            {#if cursoFiltro !== 0 && agendaids.length > 0}
                <FaixaMatriz modalidades={modalidadeEscolhido ? [modalidadeEscolhido.title] : []} dia={matrizData}>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                        disabled={carregandoMatriz || salvando || !matriz || !modalidadeEscolhido
                            || modalidadeEscolhido.eventos.length === 0}
                        onclick={() => void replicarModalidadeNaMatriz()}>
                        {diasMarcados.length > 0
                            ? `Replicar modalidade em ${diasMarcados.length} dia(s) marcado(s)`
                            : 'Replicar modalidade no dia escolhido'}
                    </button>
                </FaixaMatriz>
            {/if}
            {#if erroMatriz}
                <Alerta tom="erro" papel="alert">{erroMatriz}</Alerta>
            {/if}

            {#if cursoFiltro === 0 || agendaids.length === 0}
                <!-- Sem curso ou sem agenda escolhida não há matriz nem aviso. -->
            {:else if carregandoProgramacao}
                <p class="sys-muted" role="status" aria-busy="true">Carregando a programação das agendas…</p>
            {:else}
                <!-- A semana do dia escolhido (segunda a domingo), um dia embaixo do
                     outro: abrir o dia o escolhe para as ações e o card de qualquer
                     dia abre o evento naquele dia. -->
                <MatrizSemana {config} {modalidadeid} {agendaids} bind:dia={matrizData}
                    bind:marcados={diasMarcados} versao={versaoSemana} card={cardDaSemana}
                    filtro={filtroProgramacao} bind:resumo={resumoSemana}
                    ferramentas={campoFiltro} acoesDia={acoesDoDia} />
            {/if}

            {#snippet campoFiltro()}
                <CampoFiltro bind:valor={filtroProgramacao} />
            {/snippet}

            {#snippet acoesDoDia(data: string)}
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                    disabled={carregandoMatriz}
                    onclick={() => void detalhesDoDia(data)}>
                    Detalhes
                </button>
            {/snippet}

            <!-- Card do evento na semana: abre a edição no dia do próprio card. -->
            {#snippet cardDaSemana(linha: LinhaMatriz, evento: EventoMatriz, data: string)}
                <div class="gs-prog-evento">
                    <CartaoMatriz {evento} compacto titulo={`Abrir o evento ${evento.name} para edição`}
                        aoAbrir={() => void abrirEventoDaMatriz(linha, evento, data)} />
                    {#if evento.planomotivo === 'unidade'}
                        <AvisoSemPlano compacto unidadeid={evento.unidadesinfo[0]?.id ?? 0} eventoids={[evento.id]} />
                    {/if}
                </div>
            {/snippet}
        </form>
    {/if}
    </PainelServico>
</div>

<ModalDia aberto={diaAberto !== null && !diaPelaMatriz} dia={diaDetalhe} {agendaids} resumo={textoResumoDiaDetalhe}
    planomotivos={planosDaMatriz}
    {unidades} {nomesProjetos} {nomesSubturmas} {nomeAgenda} conflitos={sobreposicoesDoEvento}
    podeCriarEventos={!!modalidadeEscolhido && modalidadeEscolhido.eventos.length > 0}
    aoFechar={fecharDia} aoEditar={(indice) => void abrirEvento(indice)}
    aoExcluir={(alvo) => (paraExcluir = alvo)} aoExcluirVarios={excluirEventosSelecionados}
    aoCriarEventos={criarEventosDoDia} aoNovoEvento={() => void abrirEvento(null)} />

<ModalEvento aberto={eventoEmEdicao !== undefined} novo={eventoEmEdicao === null}
    erro={erro} bind:formEvento conflitos={conflitosEvento} {agendaids} {nomeAgenda}
    {cursoEvento} {cursosDoEvento} {projetoEvento} {nomesProjetos} {turmasDoProjeto}
    {subturmasDoEvento} {usuariosSubturmas} {carregandoUsuarios} {paginaEstudantes}
    {paginasEstudantes} {estudantesVisiveis} {unidadesDoProjeto} {docentesUnidade}
    {carregandoDocentesUnidade} podeExcluir={eventoDaMatriz !== null}
    aoFechar={fecharEvento} aoSalvar={salvarEvento} aoExcluir={pedirExclusaoEventoDaMatriz}
    aoEscolherCurso={escolherCursoEvento} aoAlternarSubturma={alternarSubturmaEvento}
    aoEscolherUnidade={escolherUnidadeEvento} aoPaginar={(pagina) => (paginaEstudantes = pagina)} />


<DialogoConfirmacao aberto={paraExcluir !== null} titulo="Excluir evento"
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.nome}" do dia ${dataCurta(paraExcluir.dia)}? O evento é excluído da programação agora e a ação fica no histórico de auditoria.`
        : ''}
    textoConfirmar="Excluir" aoConfirmar={() => void confirmarExclusaoEvento()}
    aoCancelar={() => (paraExcluir = null)} />

<DialogoConfirmacao aberto={paraExcluirLote !== null} titulo="Excluir eventos"
    mensagem={paraExcluirLote
        ? `Excluir ${paraExcluirLote.indices.length} evento(s) do dia ${dataCurta(paraExcluirLote.dia)}? A exclusão é imediata e fica no histórico de auditoria.`
        : ''}
    textoConfirmar="Excluir" aoConfirmar={() => void confirmarExclusaoEventos()}
    aoCancelar={() => (paraExcluirLote = null)} />

<DialogoConfirmacao aberto={excluirEventoMatriz !== null} titulo="Excluir evento da programação"
    mensagem={excluirEventoMatriz
        ? `Excluir "${excluirEventoMatriz.nome}" do dia ${dataCurta(excluirEventoMatriz.data)}? O evento é excluído da programação agora e a ação fica no histórico de auditoria.`
        : ''}
    textoConfirmar="Excluir" aoConfirmar={() => void confirmarExclusaoEventoDaMatriz()}
    aoCancelar={() => (excluirEventoMatriz = null)} />

<DialogoConfirmacao aberto={confirmar}
    titulo={eventoUnico ? 'Salvar evento' : 'Salvar programação'}
    mensagem={eventoUnico
        ? `Gravar "${eventoUnico.evento.name}" só nesta agenda? O rascunho das outras agendas não é gravado.`
        : (replicacaoMatriz !== ''
            ? `${replicacaoMatriz} Gravar a programação da agenda com ${dias.length} dia(s)?`
            : `Gravar ${dias.length} dia(s) com os eventos montados para a agenda selecionada?`)}
    textoConfirmar="Salvar" aoConfirmar={salvar}
    aoCancelar={() => {
        descartarReplicacaoPendente();
        confirmar = false;
        replicacaoMatriz = '';
        eventoUnico = null;
    }}>
    {#snippet detalhe()}
        <ul class="gs-resumo-gravacao" aria-label="Resumo do que será gravado">
            {#if eventoUnico}
                <li>{eventoUnico.evento.name}</li>
                <li>{dataCurta(eventoUnico.data)} · {eventoUnico.evento.starttime}–{eventoUnico.evento.endtime}</li>
                <li>{eventoUnico.evento.unidadeids.length} unidade(s)</li>
            {:else}
                <li>{dias.length} dia(s)</li>
                <li>{resumoRascunho.eventos} evento(s)</li>
                <li>{resumoRascunho.unidades} unidade(s)</li>
                {#if resumoRascunho.avulsos > 0}
                    <li>{resumoRascunho.avulsos} fora da modalidade</li>
                {/if}
            {/if}
        </ul>
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-prog-novo {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        min-height: 2.75rem;
    }
    .gs-prog-novo :global(svg) {
        width: 1.1rem;
        height: 1.1rem;
    }
    /* Evento na célula: o card compacto e o "Montar plano" na mesma moldura. */
    .gs-prog-evento {
        display: grid;
        gap: 0.3rem;
        padding: 0.3rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    /* Resumo do que o Salvar grava, dentro da confirmação (§8). */
    .gs-resumo-gravacao {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 0.75rem;
        margin: 0;
        padding: 0;
        list-style: none;
        font-size: 0.85rem;
        color: var(--sys-muted);
    }
</style>
