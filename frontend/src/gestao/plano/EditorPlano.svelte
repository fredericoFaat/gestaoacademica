<script lang="ts">
    /**
     * Edição do cronograma de aprendizagem (AGENTS.md §16) na disposição da referência
     * `planoAprendizagem.png`, em **dois passos**:
     *
     * 1. as **escolhas** — um ou mais **tópicos** dos cursos do Moodle e as
     *    **metodologias didáticas**, as **ementas** e os **conteúdos curriculares
     *    das ementas escolhidas** (sem ementa não há conteúdo — a mesma regra do
     *    serviço);
     * 2. os **eventos** da unidade que recebem essas escolhas, marcados no dia do
     *    calendário — a marcação **atravessa os dias**: trocar de dia não desmarca, e
     *    a lista **N evento(s) marcado(s) em M dia(s)** mostra o que está marcado em
     *    todos eles, com desmarcação individual. O **Aplicar** leva as escolhas a
     *    todos os marcados de uma vez: cada evento entra em **cada** tópico escolhido
     *    com as metodologias, ementas e conteúdos do momento. Depois de aplicar, a
     *    marcação é limpa e o ciclo recomeça — as escolhas podem ser trocadas e
     *    repassadas a outros eventos.
     *
     * A lista **Tempos de instruções no cronograma** mostra o rascunho organizado
     * por **tópico** (padrão), **data**, **ementa**, **conteúdo** ou **metodologia**
     * — só a apresentação muda; a instrução com várias ementas, conteúdos ou
     * metodologias aparece em cada grupo, e a sem nenhum fica em "Sem …". Cada
     * instrução pode
     * ser **editado no lugar** (Editar → metodologias, ementas e conteúdos → Salvar
     * escolha do evento): a troca vale só para aquele evento naquele tópico, sem
     * reaplicar as escolhas aos demais.
     *
     * O rascunho é da unidade (tópico → evento → escolhas) e só vai ao servidor no
     * **Salvar cronograma** (`plano_aprendizagem_topico_salvar`, uma chamada por tópico
     * alterado, com a confirmação do §9): o serviço substitui a lista do tópico,
     * então a gravação manda a lista **completa** de cada tópico alterado — os
     * eventos que não mudaram continuam no plano.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import CalendarioMes from '../../lib/CalendarioMes.svelte';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import { SEM_DATA, dataCurta, dataDoCalendario, dataPorExtenso, mesAno } from '../../lib/datas';
    import { inicioDoMes, mesAnterior, mesSeguinte, montarCalendario } from '../../lib/calendario';
    import { comSigla, diaDoEvento, type EventoProgramacao, type Plano, type Topico } from './tipos';

    /** Metodologias, ementas, conteúdos e avaliação de um evento num tópico. */
    interface Escolha {
        metodologiaids: number[];
        ementaids: number[];
        conteudoids: number[];
        avaliacaoid: number;
    }

    let {
        config, cursoid, unidadeid, plano, versao, aoSalvo, aoErro, eventosiniciais = [],
    }: {
        config: ConfigApp;
        cursoid: number;
        unidadeid: number;
        plano: Plano;
        /** Incrementada a cada gravação: o rascunho é relido do plano. */
        versao: number;
        aoSalvo: (mensagem: string) => void | Promise<void>;
        aoErro: (mensagem: string) => void;
        /**
         * Eventos do atalho "Montar plano" da Programação: na primeira carga o
         * calendário abre no dia do primeiro deles e todos entram marcados.
         */
        eventosiniciais?: number[];
    } = $props();

    // Os eventos do atalho valem só na primeira carga.
    let eventosIniciaisAplicados = false;

    // Dia do calendário (o mesmo das agendas filtradas).
    let dia = $state(0);
    let mes = $state(inicioDoMes(new Date()));
    // Filtro das agendas da programação (vazio = todas).
    let agendas = $state<string[]>([]);
    // Passo 1: os tópicos que recebem as escolhas e as próprias escolhas.
    let topicosAlvo = $state<number[]>([]);
    let metodologiaids = $state<number[]>([]);
    let ementaids = $state<number[]>([]);
    let conteudoids = $state<number[]>([]);
    let avaliacaoid = $state(0);
    // Passo 2: os eventos do dia marcados para receber as escolhas.
    let eventosAlvo = $state<number[]>([]);
    // Edição das escolhas de um evento já aplicado, no próprio lugar do plano.
    let edicaoTopico = $state<number | null>(null);
    let edicaoEvento = $state<number | null>(null);
    // Grupo da lista em que a edição foi aberta: a mesma instrução pode aparecer
    // em vários grupos (ementas, conteúdos, metodologias) e só um abre o formulário.
    let edicaoGrupo = $state<string | null>(null);
    // Como a lista "Tempos de instruções no cronograma" é organizada.
    type Organizacao = 'topico' | 'data' | 'ementa' | 'conteudo' | 'metodologia';
    const ORGANIZACOES: { valor: Organizacao; rotulo: string }[] = [
        { valor: 'topico', rotulo: 'Tópicos' },
        { valor: 'data', rotulo: 'Data' },
        { valor: 'ementa', rotulo: 'Ementas' },
        { valor: 'conteudo', rotulo: 'Conteúdos' },
        { valor: 'metodologia', rotulo: 'Metodologias' },
    ];
    const CHAVE_ORGANIZACAO = 'local_gestaoacademica_plano_organizacao';
    let organizacao = $state<Organizacao>(lerOrganizacao());
    let edicaoMetodologiaids = $state<number[]>([]);
    let edicaoEmentaids = $state<number[]>([]);
    let edicaoConteudoids = $state<number[]>([]);
    let edicaoAvaliacaoid = $state(0);
    // Rascunho da unidade: sectionid → eventoid → escolhas.
    let draft = $state<Record<number, Record<number, Escolha>>>({});
    let aplicado = $state('');
    let confirmando = $state(false);
    let salvando = $state(false);

    const eventoPorId = $derived(new Map(plano.eventos.map((e) => [e.id, e])));
    // O evento reprogramado para esta unidade pela lista de presença fica fora da
    // Edição: o cronograma de aprendizagem da turma dele é o da unidade original (a Visualização o mostra).
    const eventosEditaveis = $derived(plano.eventos.filter((e) => !(e.reprogramadode?.length)));
    const metodologiaPorId = $derived(new Map(plano.metodologias.map((m) => [m.id, m.sigla || m.titulo])));
    const ementaPorId = $derived(new Map(plano.ementas.map((e) => [e.id, e.titulo])));
    const conteudoPorId = $derived(new Map(plano.ementas
        .flatMap((e) => e.conteudos.map((c) => [c.id, c.titulo] as [number, string]))));
    const tiposAvaliacao = $derived(new Map(plano.avaliacoes.tipos.map((t) => [t.id, t.title])));
    const avaliacaoObjetoPorId = $derived(new Map(
        plano.avaliacoes.vinculos.flatMap((v) => v.avaliacoes).map((a) => [a.id, a]),
    ));
    const opcoesAvaliacoes = $derived(plano.avaliacoes.vinculos.flatMap((v) => v.avaliacoes).map((a) => {
        const base = a.sigla ? `${a.sigla} (${a.title})` : a.title;
        const tipo = tiposAvaliacao.get(a.avaliacaotipoid) ?? '';
        return { id: a.id, nome: tipo ? `${base} · ${tipo}` : base };
    }));
    const avaliacaoPorId = $derived(new Map(opcoesAvaliacoes.map((a) => [a.id, a.nome])));
    const grupos = $derived.by(() => {
        const mapa = new Map<number, { curso: string; topicos: Topico[] }>();
        for (const topico of plano.topicos) {
            const grupo = mapa.get(topico.courseid) ?? { curso: topico.curso, topicos: [] };
            grupo.topicos.push(topico);
            mapa.set(topico.courseid, grupo);
        }
        return [...mapa.values()];
    });
    // Agendas oferecidas no filtro, na ordem em que aparecem nos eventos.
    const agendaOpcoes = $derived([...new Set(eventosEditaveis.map((e) => e.agenda).filter(Boolean))]);
    const celulas = $derived(montarCalendario(mes));
    const eventosDoDia = $derived(eventosEditaveis
        .filter((e) => diaDoEvento(e) === dia && (agendas.length === 0 || agendas.includes(e.agenda)))
        .sort((a, b) => a.starttime.localeCompare(b.starttime)));
    /** Eventos marcados agrupados pelo dia: a marcação vale para vários dias. */
    const marcadosPorDia = $derived.by(() => {
        const grupos = new Map<number, EventoProgramacao[]>();
        for (const evento of eventosEditaveis) {
            if (!eventosAlvo.includes(evento.id)) continue;
            const data = diaDoEvento(evento);
            grupos.set(data, [...(grupos.get(data) ?? []), evento]);
        }
        return [...grupos.entries()]
            .sort(([a], [b]) => a - b)
            .map(([data, eventos]) => ({
                data,
                eventos: eventos.sort((a, b) => a.starttime.localeCompare(b.starttime)
                    || a.nome.localeCompare(b.nome)),
            }));
    });
    /** Tópicos do rascunho que já têm o evento (para o cartão do dia). */
    const topicosPorEvento = $derived.by(() => {
        const mapa = new Map<number, Topico[]>();
        for (const topico of plano.topicos) {
            for (const id of Object.keys(draft[topico.sectionid] ?? {}).map(Number)) {
                const lista = mapa.get(id) ?? [];
                lista.push(topico);
                mapa.set(id, lista);
            }
        }
        return mapa;
    });
    const totalNoPlano = $derived(Object.values(draft).reduce((total, mapa) => total + Object.keys(mapa).length, 0));
    const podeAplicar = $derived(topicosAlvo.length > 0
        && eventosAlvo.length > 0
        && (metodologiaids.length + ementaids.length + conteudoids.length + (avaliacaoid > 0 ? 1 : 0)) > 0);
    /** Tópicos cujo rascunho difere do gravado: só eles são enviados no Salvar. */
    const topicosAlterados = $derived.by(() => {
        const saida: number[] = [];
        for (const topico of plano.topicos) {
            const rascunho = draft[topico.sectionid] ?? {};
            const gravado = new Map(topico.eventos.map((e) => [e.eventoid, e]));
            const ids = new Set([...Object.keys(rascunho).map(Number), ...gravado.keys()]);
            for (const id of ids) {
                const atual = rascunho[id];
                const anterior = gravado.get(id);
                if (!atual || !anterior
                    || !mesmoConjunto(atual.metodologiaids, anterior.metodologiaids)
                    || !mesmoConjunto(atual.ementaids, anterior.ementaids)
                    || !mesmoConjunto(atual.conteudoids, anterior.conteudoids)
                    || Number(atual.avaliacaoid ?? 0) !== Number(anterior.avaliacaoid ?? 0)) {
                    saida.push(topico.sectionid);
                    break;
                }
            }
        }
        return saida;
    });
    const alterado = $derived(topicosAlterados.length > 0);

    /** Uma instrução do rascunho num tópico (a unidade da lista do cronograma). */
    interface ItemPlano {
        sectionid: number;
        eventoid: number;
        escolha: Escolha;
    }

    /** Ordem cronológica das instruções (dia, início, nome). */
    function compararItens(a: ItemPlano, b: ItemPlano): number {
        const ea = eventoPorId.get(a.eventoid);
        const eb = eventoPorId.get(b.eventoid);
        if (!ea || !eb) return (ea ? -1 : eb ? 1 : 0) || a.eventoid - b.eventoid;
        return diaDoEvento(ea) - diaDoEvento(eb)
            || ea.starttime.localeCompare(eb.starttime)
            || ea.nome.localeCompare(eb.nome)
            || a.sectionid - b.sectionid;
    }

    /**
     * Grupos da lista conforme a organização escolhida. Por ementa, conteúdo ou
     * metodologia a instrução entra em cada grupo das suas escolhas; sem nenhuma,
     * no grupo "Sem …" (no fim). Os grupos seguem a ordem do plano (tópicos,
     * ementas e conteúdos do currículo, catálogo de metodologias); por data, a
     * ordem cronológica. Dentro do grupo, as instruções vêm em ordem cronológica.
     */
    const gruposPlano = $derived.by(() => {
        const itens: ItemPlano[] = [];
        for (const topico of plano.topicos) {
            for (const [id, escolha] of Object.entries(draft[topico.sectionid] ?? {})) {
                itens.push({ sectionid: topico.sectionid, eventoid: Number(id), escolha });
            }
        }
        itens.sort(compararItens);
        const grupos: { chave: string; titulo: string; itens: ItemPlano[] }[] = [];
        const porIds = (prefixo: string, catalogo: { id: number; titulo: string }[],
            ids: (item: ItemPlano) => number[], semTitulo: string): void => {
            for (const entrada of catalogo) {
                const doGrupo = itens.filter((item) => ids(item).includes(entrada.id));
                if (doGrupo.length > 0) {
                    grupos.push({ chave: `${prefixo}:${entrada.id}`, titulo: entrada.titulo, itens: doGrupo });
                }
            }
            const conhecidos = new Set(catalogo.map((entrada) => entrada.id));
            const sem = itens.filter((item) => !ids(item).some((id) => conhecidos.has(id)));
            if (sem.length > 0) grupos.push({ chave: `${prefixo}:0`, titulo: semTitulo, itens: sem });
        };
        if (organizacao === 'topico') {
            for (const topico of plano.topicos) {
                const doGrupo = itens.filter((item) => item.sectionid === topico.sectionid);
                if (doGrupo.length > 0) {
                    grupos.push({ chave: `topico:${topico.sectionid}`,
                        titulo: `${topico.numero}. ${topico.nome} · ${topico.curso}`, itens: doGrupo });
                }
            }
        } else if (organizacao === 'data') {
            const porDia = new Map<number, ItemPlano[]>();
            for (const item of itens) {
                const evento = eventoPorId.get(item.eventoid);
                const chave = evento ? diaDoEvento(evento) : 0;
                porDia.set(chave, [...(porDia.get(chave) ?? []), item]);
            }
            for (const [chave, doGrupo] of porDia) {
                grupos.push({ chave: `data:${chave}`,
                    titulo: chave ? dataPorExtenso(chave) : 'Fora da programação', itens: doGrupo });
            }
        } else if (organizacao === 'ementa') {
            porIds('ementa', plano.ementas.map((e) => ({ id: e.id, titulo: e.titulo })),
                (item) => item.escolha.ementaids, 'Sem ementa');
        } else if (organizacao === 'conteudo') {
            const vistos = new Set<number>();
            const conteudos = plano.ementas.flatMap((e) => e.conteudos)
                .filter((c) => !vistos.has(c.id) && vistos.add(c.id))
                .map((c) => ({ id: c.id, titulo: c.titulo }));
            porIds('conteudo', conteudos, (item) => item.escolha.conteudoids, 'Sem conteúdo curricular');
        } else {
            porIds('metodologia', plano.metodologias.map((m) => ({ id: m.id, titulo: comSigla(m.titulo, m.sigla) })),
                (item) => item.escolha.metodologiaids, 'Sem metodologia');
        }
        return grupos;
    });

    /** Organização guardada no navegador (conveniência da tela; padrão: tópicos). */
    function lerOrganizacao(): Organizacao {
        try {
            const valor = localStorage.getItem(CHAVE_ORGANIZACAO);
            if (valor && ORGANIZACOES.some((o) => o.valor === valor)) return valor as Organizacao;
        } catch {
            // Sem armazenamento (janela privada, bloqueio): fica o padrão.
        }
        return 'topico';
    }

    function organizarPor(valor: Organizacao): void {
        organizacao = valor;
        fecharEdicao();
        try {
            localStorage.setItem(CHAVE_ORGANIZACAO, valor);
        } catch {
            // Sem armazenamento: vale até recarregar a página.
        }
    }

    function tituloDoTopico(sectionid: number): string {
        const topico = plano.topicos.find((t) => t.sectionid === sectionid);
        return topico ? `${topico.numero}. ${topico.nome}` : '';
    }

    function mesmoConjunto(a: number[], b: number[]): boolean {
        if (a.length !== b.length) return false;
        const conjunto = new Set(b.map(Number));
        return a.every((id) => conjunto.has(Number(id)));
    }

    /** Relê o rascunho do plano gravado (primeira carga, Desfazer e depois de salvar). */
    function carregarRascunho(): void {
        const novo: Record<number, Record<number, Escolha>> = {};
        for (const topico of plano.topicos) {
            novo[topico.sectionid] = Object.fromEntries(topico.eventos.map((evento) => [evento.eventoid, {
                metodologiaids: [...evento.metodologiaids],
                ementaids: [...evento.ementaids],
                conteudoids: [...evento.conteudoids],
                avaliacaoid: Number(evento.avaliacaoid ?? 0),
            }]));
        }
        draft = novo;
        aplicado = '';
        eventosAlvo = [];
        fecharEdicao();
        // Escolhas e tópicos que sumiram da unidade saem da seleção.
        const secoes = new Set(plano.topicos.map((topico) => topico.sectionid));
        topicosAlvo = topicosAlvo.filter((id) => secoes.has(id));
        const ementas = new Set(plano.ementas.map((ementa) => ementa.id));
        const metodologias = new Set(plano.metodologias.map((metodologia) => metodologia.id));
        ementaids = ementaids.filter((id) => ementas.has(id));
        metodologiaids = metodologiaids.filter((id) => metodologias.has(id));
        conteudoids = conteudoids.filter((id) => opcoesConteudos(ementaids).some((c) => c.id === id));
        if (avaliacaoid > 0 && !opcoesAvaliacoes.some((a) => a.id === avaliacaoid)) {
            avaliacaoid = 0;
        }
    }

    // Primeira carga e depois de cada gravação: relê o rascunho e volta ao primeiro
    // dia com eventos quando o calendário ainda não tem dia escolhido.
    $effect(() => {
        if (versao >= 0) {
            untrack(() => {
                carregarRascunho();
                if (!eventosIniciaisAplicados) {
                    eventosIniciaisAplicados = true;
                    const pedidos = new Set(eventosiniciais.map(Number));
                    const iniciais = eventosEditaveis.filter((e) => pedidos.has(Number(e.id)));
                    if (iniciais.length) {
                        dia = diaDoEvento(iniciais[0]);
                        mes = inicioDoMes(new Date(dia * 1000));
                        agendas = [];
                        eventosAlvo = iniciais.map((e) => e.id);
                    }
                }
                if (dia === 0) {
                    const primeiro = eventosEditaveis[0];
                    if (primeiro) {
                        dia = diaDoEvento(primeiro);
                        mes = inicioDoMes(new Date(dia * 1000));
                    }
                }
            });
        }
    });

    /** Conteúdos das ementas escolhidas (o rótulo leva as competências). */
    function opcoesConteudos(ids: number[]): { id: number; nome: string }[] {
        const vistos = new Set<number>();
        const saida: { id: number; nome: string }[] = [];
        for (const ementa of plano.ementas.filter((e) => ids.includes(e.id))) {
            for (const conteudo of ementa.conteudos) {
                if (vistos.has(conteudo.id)) continue;
                vistos.add(conteudo.id);
                const comp = conteudo.competencias.map((c) => c.sigla || c.titulo).join(', ');
                saida.push({ id: conteudo.id, nome: comp ? `${conteudo.titulo} — ${comp}` : conteudo.titulo });
            }
        }
        return saida;
    }

    /** Ao tirar uma ementa, os conteúdos dela saem da escolha. */
    function trocarEmentas(ids: number[]): void {
        ementaids = ids;
        const permitidos = new Set(opcoesConteudos(ids).map((conteudo) => conteudo.id));
        conteudoids = conteudoids.filter((id) => permitidos.has(id));
    }

    /** Ementas vinculadas à avaliação e todos os conteúdos curriculares dessas ementas. */
    function selecaoPorAvaliacao(id: number): { ementas: number[]; conteudos: number[] } | null {
        if (id <= 0) return null;
        const av = avaliacaoObjetoPorId.get(id);
        if (!av || av.ementaids.length === 0) return null;
        const validas = new Set(plano.ementas.map((e) => e.id));
        const ementas = av.ementaids.filter((eid) => validas.has(eid));
        if (ementas.length === 0) return null;
        return {
            ementas,
            conteudos: opcoesConteudos(ementas).map((c) => c.id),
        };
    }

    /** Ao escolher uma avaliação, marca automaticamente suas ementas e todos os conteúdos delas. */
    function trocarAvaliacao(id: number): void {
        avaliacaoid = id;
        const auto = selecaoPorAvaliacao(id);
        if (auto) {
            ementaids = auto.ementas;
            conteudoids = auto.conteudos;
        }
    }

    /** Ao escolher uma avaliação na edição da instrução, marca suas ementas e conteúdos. */
    function trocarAvaliacaoEdicao(id: number): void {
        edicaoAvaliacaoid = id;
        const auto = selecaoPorAvaliacao(id);
        if (auto) {
            edicaoEmentaids = auto.ementas;
            edicaoConteudoids = auto.conteudos;
        }
    }

    /** Abre a edição das escolhas de um evento aplicado, sem mexer nos outros. */
    function editar(sectionid: number, eventoid: number, grupo: string | null = null): void {
        const escolha = draft[sectionid]?.[eventoid];
        if (!escolha) return;
        edicaoGrupo = grupo;
        edicaoTopico = sectionid;
        edicaoEvento = eventoid;
        edicaoMetodologiaids = [...escolha.metodologiaids];
        edicaoEmentaids = [...escolha.ementaids];
        edicaoConteudoids = [...escolha.conteudoids];
        edicaoAvaliacaoid = Number(escolha.avaliacaoid ?? 0);
    }

    function editandoEvento(sectionid: number, eventoid: number, grupo: string | null = null): boolean {
        return edicaoTopico === sectionid && edicaoEvento === eventoid && edicaoGrupo === grupo;
    }

    function fecharEdicao(): void {
        edicaoTopico = null;
        edicaoEvento = null;
        edicaoGrupo = null;
        edicaoMetodologiaids = [];
        edicaoEmentaids = [];
        edicaoConteudoids = [];
        edicaoAvaliacaoid = 0;
    }

    /** Ao tirar uma ementa da edição, os conteúdos dela saem da escolha do evento. */
    function trocarEmentasEdicao(ids: number[]): void {
        edicaoEmentaids = ids;
        const permitidos = new Set(opcoesConteudos(ids).map((conteudo) => conteudo.id));
        edicaoConteudoids = edicaoConteudoids.filter((id) => permitidos.has(id));
    }

    /** Grava as escolhas editadas só no evento aberto (os demais ficam como estão). */
    function salvarEdicao(): void {
        if (edicaoTopico === null || edicaoEvento === null) return;
        const sectionid = edicaoTopico;
        const eventoid = edicaoEvento;
        const doTopico = { ...(draft[sectionid] ?? {}) };
        doTopico[eventoid] = {
            metodologiaids: [...edicaoMetodologiaids],
            ementaids: [...edicaoEmentaids],
            conteudoids: [...edicaoConteudoids],
            avaliacaoid: edicaoAvaliacaoid,
        };
        draft = { ...draft, [sectionid]: doTopico };
        const topico = plano.topicos.find((t) => t.sectionid === sectionid);
        fecharEdicao();
        aplicado = `Escolhas de ${rotuloDoEvento(eventoid)} atualizadas`
            + (topico ? ` no tópico ${topico.numero}. ${topico.nome}` : '') + '.';
        if (topicosAlterados.length > 0) {
            confirmando = true;
        }
    }

    function alternarTopico(sectionid: number): void {
        topicosAlvo = topicosAlvo.includes(sectionid)
            ? topicosAlvo.filter((id) => id !== sectionid)
            : [...topicosAlvo, sectionid];
    }

    function alternarEvento(id: number): void {
        eventosAlvo = eventosAlvo.includes(id) ? eventosAlvo.filter((x) => x !== id) : [...eventosAlvo, id];
    }

    /** Junta o dia visível à marcação (a dos outros dias fica). */
    function selecionarDia(): void {
        eventosAlvo = [...new Set([...eventosAlvo, ...eventosDoDia.map((evento) => evento.id)])];
    }

    function alternarAgenda(agenda: string): void {
        agendas = agendas.includes(agenda) ? agendas.filter((a) => a !== agenda) : [...agendas, agenda];
    }

    /** Passo 2: as escolhas do momento vão para cada evento marcado, em cada tópico escolhido. */
    function aplicar(): void {
        if (!podeAplicar) return;
        const novo: Record<number, Record<number, Escolha>> = { ...draft };
        for (const sectionid of topicosAlvo) {
            const doTopico = { ...(novo[sectionid] ?? {}) };
            for (const eventoid of eventosAlvo) {
                doTopico[eventoid] = {
                    metodologiaids: [...metodologiaids],
                    ementaids: [...ementaids],
                    conteudoids: [...conteudoids],
                    avaliacaoid,
                };
            }
            novo[sectionid] = doTopico;
        }
        draft = novo;
        // A aplicação grava por cima: um editor aberto ficaria com valores velhos.
        fecharEdicao();
        aplicado = `Escolhas aplicadas a ${eventosAlvo.length} instrução(ões) em ${marcadosPorDia.length} dia(s), `
            + `em ${topicosAlvo.length} tópico(s).`;
        eventosAlvo = [];
    }

    /** Tira o evento do tópico no rascunho (some no Salvar). */
    function remover(sectionid: number, eventoid: number): void {
        if (!draft[sectionid]?.[eventoid]) return;
        const doTopico = { ...draft[sectionid] };
        delete doTopico[eventoid];
        draft = { ...draft, [sectionid]: doTopico };
        // O evento removido não pode continuar aberto para edição.
        if (editandoEvento(sectionid, eventoid)) fecharEdicao();
        aplicado = '';
    }

    function contagemDoDia(ts: number): number {
        return eventosEditaveis.filter((e) => diaDoEvento(e) === ts
            && (agendas.length === 0 || agendas.includes(e.agenda))).length;
    }

    /**
     * Eventos do dia que já têm registro no plano (em algum tópico do rascunho:
     * o gravado e o aplicado ainda não salvo), com o mesmo filtro de agendas.
     */
    function noPlanoDoDia(ts: number): number {
        return eventosEditaveis.filter((e) => diaDoEvento(e) === ts
            && (agendas.length === 0 || agendas.includes(e.agenda))
            && topicosPorEvento.has(e.id)).length;
    }

    function rotuloDoEvento(eventoid: number): string {
        const evento = eventoPorId.get(eventoid);
        if (!evento) return `Instrução #${eventoid} (fora da programação)`;
        return `${dataDoCalendario(evento.datacalendario, evento.data)} · ${evento.starttime}–${evento.endtime} · ${evento.nome}`;
    }

    function nomesMetodologias(ids: number[]): string {
        return ids.map((id) => metodologiaPorId.get(id)).filter((nome): nome is string => !!nome).join(', ');
    }

    function nomesEmentas(ids: number[]): string {
        return ids.map((id) => ementaPorId.get(id)).filter((nome): nome is string => !!nome).join(', ');
    }

    function nomesConteudos(ids: number[]): string {
        return ids.map((id) => conteudoPorId.get(id)).filter((nome): nome is string => !!nome).join(', ');
    }

    async function salvar(): Promise<void> {
        confirmando = false;
        const sections = topicosAlterados;
        if (sections.length === 0) return;
        salvando = true;
        let gravados = 0;
        for (const sectionid of sections) {
            // O serviço substitui a lista do tópico: manda a lista completa dele.
            const eventos = Object.entries(draft[sectionid] ?? {})
                .map(([id, escolha]) => ({ eventoid: Number(id), ...escolha }));
            const r = await operationApi<{ eventos: number }>(config.apiUrl, config.sesskey,
                'plano_aprendizagem_topico_salvar', { cursoid, unidadeid, sectionid, eventos });
            if (!r.ok) {
                salvando = false;
                aoErro(r.error);
                return;
            }
            gravados += r.eventos;
        }
        salvando = false;
        await aoSalvo(`Cronograma de aprendizagem salvo: ${gravados} instrução(ões) em ${sections.length} tópico(s).`);
    }
</script>

{#if plano.topicos.length === 0}
    <p class="sys-vazio">A unidade didática não tem tópicos de curso do Moodle.</p>
{:else}
    <div class="gs-pl-ed-filtros">
        <span class="gs-pl-ed-titulo" id="gs-pl-ed-agendas">Agendas</span>
        <div class="gs-pl-ed-chips" role="group" aria-labelledby="gs-pl-ed-agendas">
            <button type="button" class="gs-pl-ed-chip" aria-pressed={agendas.length === 0}
                onclick={() => (agendas = [])}>Todas</button>
            {#each agendaOpcoes as agenda (agenda)}
                <button type="button" class="gs-pl-ed-chip" aria-pressed={agendas.includes(agenda)}
                    onclick={() => alternarAgenda(agenda)}>{agenda}</button>
            {/each}
        </div>
    </div>

    <div class="gs-pl-ed">
        <!-- Passo 1a: os tópicos que recebem as escolhas -->
        <aside class="gs-pl-ed-coluna gs-pl-ed-topicos" aria-label="Tópicos do curso">
            <h5 class="gs-pl-ed-titulo">1. Tópicos</h5>
            <div class="gs-pl-ed-chips">
                <button type="button" class="gs-pl-ed-chip"
                    onclick={() => (topicosAlvo = plano.topicos.map((topico) => topico.sectionid))}>Todos</button>
                <button type="button" class="gs-pl-ed-chip" onclick={() => (topicosAlvo = [])}>Nenhum</button>
            </div>
            {#each grupos as grupo (grupo.curso)}
                <p class="gs-pl-ed-curso">{grupo.curso}</p>
                <ul class="gs-pl-ed-lista-topicos">
                    {#each grupo.topicos as topico (topico.sectionid)}
                        {@const total = Object.keys(draft[topico.sectionid] ?? {}).length}
                        <li>
                            <label class="gs-pl-ed-topico"
                                class:gs-pl-ed-topico-ativo={topicosAlvo.includes(topico.sectionid)}>
                                <input type="checkbox" checked={topicosAlvo.includes(topico.sectionid)}
                                    onchange={() => alternarTopico(topico.sectionid)} />
                                <span class="gs-pl-ed-topico-num">{topico.numero}</span>
                                <span class="gs-pl-ed-topico-nome">{topico.nome}</span>
                                {#if total}<Selo tom="info" tamanho="sm">{total}</Selo>{/if}
                            </label>
                        </li>
                    {/each}
                </ul>
            {/each}
        </aside>

        <!-- Passo 1b: metodologias, ementas e conteúdos + calendário -->
        <div class="gs-pl-ed-coluna gs-pl-ed-centro">
            <CalendarioMes titulo="Calendário da unidade" rotulo={mesAno(mes)} {celulas}
                aoAnterior={() => (mes = mesAnterior(mes))} aoSeguinte={() => (mes = mesSeguinte(mes))}
                aoDia={(novo) => (dia = novo)} rotuloDia={(celula) => dataCurta(celula.data)}
                selecionado={(ts) => ts === dia} contagem={contagemDoDia} destaque={noPlanoDoDia} />
            <p class="gs-pl-ed-legenda">
                <span class="gs-pl-ed-legenda-marca" aria-hidden="true"></span>
                Dia com instruções da unidade didática
            </p>
            <p class="gs-pl-ed-legenda">
                <span class="gs-pl-ed-legenda-marca gs-pl-ed-legenda-plano" aria-hidden="true"></span>
                ✓ Instruções já registradas no plano
            </p>

            <h5 class="gs-pl-ed-titulo">2. Metodologias, ementas, conteúdos e avaliação</h5>
            <div class="gs-pl-ed-escolhas">
                <div class="gs-pl-ed-grupo">
                    <MultiSelect rotulo={`Metodologias didáticas (${metodologiaids.length})`}
                        opcoes={plano.metodologias.map((m) => ({ id: m.id, nome: comSigla(m.titulo, m.sigla) }))}
                        bind:selecionados={metodologiaids}
                        textoVazio="Nenhuma metodologia cadastrada." />
                </div>
                <div class="gs-pl-ed-grupo">
                    <MultiSelect rotulo={`Ementas (${ementaids.length})`}
                        opcoes={plano.ementas.map((e) => ({ id: e.id, nome: e.titulo }))}
                        bind:selecionados={() => ementaids, (v) => trocarEmentas(v)}
                        textoVazio="A unidade didática não tem ementas." />
                </div>
                <div class="gs-pl-ed-grupo">
                    <MultiSelect rotulo={`Conteúdos curriculares (${conteudoids.length})`}
                        opcoes={opcoesConteudos(ementaids)}
                        bind:selecionados={conteudoids}
                        desabilitado={ementaids.length === 0}
                        textoVazio="Escolha antes uma ementa." />
                </div>
                <div class="gs-pl-ed-grupo">
                    <label class="sys-label" for="gs-pl-ed-avaliacao">Avaliação da unidade</label>
                    <select id="gs-pl-ed-avaliacao" class="sys-selecao" value={avaliacaoid}
                        onchange={(e) => trocarAvaliacao(Number(e.currentTarget.value))}
                        disabled={opcoesAvaliacoes.length === 0}>
                        <option value={0}>
                            {opcoesAvaliacoes.length === 0 ? 'Nenhuma avaliação cadastrada.' : 'Sem avaliação'}
                        </option>
                        {#each opcoesAvaliacoes as av (av.id)}
                            <option value={av.id}>{av.nome}</option>
                        {/each}
                    </select>
                </div>
            </div>
            <p class="gs-pl-ed-resumo" role="status">
                {metodologiaids.length} metodologia(s) · {ementaids.length} ementa(s) · {conteudoids.length} conteúdo(s){avaliacaoid > 0 ? ' · 1 avaliação' : ''}
                escolhidos
            </p>
            {#if aplicado}
                <p class="gs-pl-ed-aplicado" role="status">{aplicado} {alterado ? 'Alterações não salvas.' : ''}</p>
            {/if}
        </div>

        <!-- Passo 2: os eventos do dia que recebem as escolhas -->
        <div class="gs-pl-ed-coluna gs-pl-ed-dia">
            <h5 class="gs-pl-ed-dia-titulo" aria-live="polite">{dia ? dataPorExtenso(dia) : 'Escolha um dia no calendário'}</h5>
            {#if !dia}
                <p class="sys-muted">Escolha um dia no calendário para ver e marcar as instruções.</p>
            {:else if eventosDoDia.length === 0}
                <p class="sys-vazio">
                    Nenhuma instrução da unidade didática neste dia{agendas.length ? ' nas agendas escolhidas' : ''}.
                </p>
            {:else}
                <div class="gs-pl-ed-chips">
                    <button type="button" class="gs-pl-ed-chip" onclick={selecionarDia}>Selecionar todos do dia</button>
                    {#if eventosAlvo.length > 0}
                        <button type="button" class="gs-pl-ed-chip" onclick={() => (eventosAlvo = [])}>Limpar seleção</button>
                    {/if}
                </div>
                {#each eventosDoDia as evento (evento.id)}
                    {@const marcado = eventosAlvo.includes(evento.id)}
                    {@const nosTopicos = topicosPorEvento.get(evento.id) ?? []}
                    {@const avaliacoesEvento = [...new Set(nosTopicos.map((t) => draft[t.sectionid]?.[evento.id]?.avaliacaoid ?? 0).filter((id) => id > 0))]}
                    <article class="gs-pl-ed-evento" class:gs-pl-ed-evento-marcado={marcado}
                        class:gs-pl-ed-evento-noplano={nosTopicos.length > 0}>
                        <label class="gs-pl-ed-evento-cabecalho">
                            <input type="checkbox" checked={marcado} onchange={() => alternarEvento(evento.id)} />
                            <span class="gs-pl-ed-evento-hora">{evento.starttime}–{evento.endtime}</span>
                            <span class="gs-pl-ed-evento-texto">
                                <strong>{evento.nome}</strong>
                                <span class="sys-muted">{evento.agenda || SEM_DATA}</span>
                                {#if plano.unidade.sigla}
                                    <span class="gs-pl-ed-evento-unidade">
                                        <Selo tom="aviso" tamanho="sm">{plano.unidade.sigla}</Selo>
                                    </span>
                                {/if}
                                {#each avaliacoesEvento as avId (avId)}
                                    <span class="gs-pl-ed-evento-unidade">
                                        <Selo tom="info" tamanho="sm">{avaliacaoPorId.get(avId) ?? `#${avId}`}</Selo>
                                    </span>
                                {/each}
                            </span>
                        </label>
                        {#if nosTopicos.length > 0}
                            <p class="gs-pl-ed-evento-plano">
                                <Selo tom="sucesso" tamanho="sm">✓ No cronograma</Selo>
                                {nosTopicos.map((topico) => `${topico.numero}. ${topico.nome}`).join(' · ')}
                            </p>
                        {/if}
                    </article>
                {/each}
            {/if}

            <!-- A marcação atravessa os dias: os eventos de todos eles recebem as escolhas de uma vez. -->
            <div class="gs-pl-ed-marcados">
                <p class="gs-pl-ed-marcados-resumo" role="status">
                    {eventosAlvo.length} instrução(ões) marcada(s) em {marcadosPorDia.length} dia(s)
                </p>
                {#if marcadosPorDia.length > 0}
                    <ul class="gs-pl-ed-marcados-lista">
                        {#each marcadosPorDia as grupo (grupo.data)}
                            <li class="gs-pl-ed-marcados-dia">
                                <p class="gs-pl-ed-marcados-data">{dataPorExtenso(grupo.data)}</p>
                                <div class="gs-pl-ed-chips">
                                    {#each grupo.eventos as evento (evento.id)}
                                        <button type="button" class="gs-pl-ed-chip gs-pl-ed-chip-marcado"
                                            aria-label={`Desmarcar ${evento.starttime} ${evento.nome} de ${dataCurta(grupo.data)}`}
                                            onclick={() => alternarEvento(evento.id)}>
                                            {evento.starttime} {evento.nome}
                                            <span aria-hidden="true">×</span>
                                        </button>
                                    {/each}
                                </div>
                            </li>
                        {/each}
                    </ul>
                {/if}
                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm gs-pl-ed-aplicar"
                    disabled={!podeAplicar || salvando} onclick={aplicar}>
                    {eventosAlvo.length === 0
                        ? 'Aplicar às instruções marcadas'
                        : `Aplicar às ${eventosAlvo.length} instrução(ões) marcada(s)`}
                </button>
                {#if eventosAlvo.length > 0 && topicosAlvo.length === 0}
                    <p class="sys-muted">Marque ao menos um tópico no passo 1.</p>
                {:else if eventosAlvo.length > 0 && (metodologiaids.length + ementaids.length + conteudoids.length + (avaliacaoid > 0 ? 1 : 0)) === 0}
                    <p class="sys-muted">Escolha ao menos uma metodologia, ementa, conteúdo ou avaliação no passo 2.</p>
                {/if}
            </div>
        </div>
    </div>

    <!-- O plano do rascunho, tópico a tópico (o que o Salvar grava) -->
    <section class="gs-pl-ed-plano" aria-labelledby="gs-pl-ed-plano-titulo">
        <h5 class="gs-pl-ed-titulo" id="gs-pl-ed-plano-titulo">Tempos de instruções no cronograma ({totalNoPlano})</h5>
        {#if totalNoPlano === 0}
            <p class="sys-muted">Nenhuma instrução no plano: escolha tópicos, metodologias, ementas, conteúdos e avaliação e depois as instruções.</p>
        {:else}
            <div class="gs-pl-ed-filtros">
                <span class="sys-label" id="gs-pl-ed-organizar">Organizar por</span>
                <div class="gs-pl-ed-chips" role="group" aria-labelledby="gs-pl-ed-organizar">
                    {#each ORGANIZACOES as opcao (opcao.valor)}
                        <button type="button" class="gs-pl-ed-chip" aria-pressed={organizacao === opcao.valor}
                            onclick={() => organizarPor(opcao.valor)}>{opcao.rotulo}</button>
                    {/each}
                </div>
            </div>
            {#each gruposPlano as grupo (grupo.chave)}
                <details class="gs-pl-ed-detalhe">
                    <summary>{grupo.titulo} ({grupo.itens.length})</summary>
                    <ul class="gs-pl-ed-lista-eventos">
                        {#each grupo.itens as item (`${item.sectionid}:${item.eventoid}`)}
                            {@const eventoid = item.eventoid}
                            {@const escolha = item.escolha}
                            {@const topico = { sectionid: item.sectionid, nome: tituloDoTopico(item.sectionid) }}
                            {@const aberto = editandoEvento(topico.sectionid, eventoid, grupo.chave)}
                                <li class="gs-pl-ed-mini">
                                    <div class="gs-pl-ed-mini-texto">
                                        <strong>{rotuloDoEvento(eventoid)}</strong>
                                        {#if organizacao !== 'topico' && topico.nome}
                                            <span>Tópico: {topico.nome}</span>
                                        {/if}
                                        {#if eventoPorId.get(eventoid)?.agenda}
                                            <span>Agenda: {eventoPorId.get(eventoid)?.agenda}</span>
                                        {/if}
                                        {#if escolha.metodologiaids.length > 0}
                                            <span class="gs-pl-ed-mini-metodos">Metodologias: {nomesMetodologias(escolha.metodologiaids)}</span>
                                        {/if}
                                        {#if escolha.ementaids.length > 0}
                                            <span>Ementas: {nomesEmentas(escolha.ementaids)}</span>
                                        {/if}
                                        {#if escolha.conteudoids.length > 0}
                                            <span>Conteúdos: {nomesConteudos(escolha.conteudoids)}</span>
                                        {/if}
                                        {#if escolha.avaliacaoid > 0}
                                            <span>Avaliação: {avaliacaoPorId.get(escolha.avaliacaoid) ?? `#${escolha.avaliacaoid}`}</span>
                                        {/if}
                                    </div>
                                    <div class="gs-pl-ed-mini-acoes">
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                            aria-expanded={aberto}
                                            onclick={() => (aberto ? fecharEdicao() : editar(topico.sectionid, eventoid, grupo.chave))}>
                                            {aberto ? 'Fechar' : 'Editar'}
                                        </button>
                                        <button type="button" class="gs-pl-ed-remover"
                                            aria-label={`Remover ${rotuloDoEvento(eventoid)} do tópico ${topico.nome}`}
                                            onclick={() => remover(topico.sectionid, eventoid)}>×</button>
                                    </div>
                                    {#if aberto}
                                        <form class="gs-pl-ed-editor"
                                            aria-label={`Escolhas de ${rotuloDoEvento(eventoid)} no tópico ${topico.nome}`}
                                            onsubmit={(evento) => { evento.preventDefault(); salvarEdicao(); }}>
                                            <div class="gs-pl-ed-grupo">
                                                <MultiSelect rotulo={`Metodologias didáticas (${edicaoMetodologiaids.length})`}
                                                    opcoes={plano.metodologias.map((m) => ({ id: m.id, nome: comSigla(m.titulo, m.sigla) }))}
                                                    bind:selecionados={edicaoMetodologiaids}
                                                    textoVazio="Nenhuma metodologia cadastrada." />
                                            </div>
                                            <div class="gs-pl-ed-grupo">
                                                <MultiSelect rotulo={`Ementas (${edicaoEmentaids.length})`}
                                                    opcoes={plano.ementas.map((e) => ({ id: e.id, nome: e.titulo }))}
                                                    bind:selecionados={() => edicaoEmentaids, (v) => trocarEmentasEdicao(v)}
                                                    textoVazio="A unidade didática não tem ementas." />
                                            </div>
                                            <div class="gs-pl-ed-grupo">
                                                <MultiSelect rotulo={`Conteúdos curriculares (${edicaoConteudoids.length})`}
                                                    opcoes={opcoesConteudos(edicaoEmentaids)}
                                                    bind:selecionados={edicaoConteudoids}
                                                    desabilitado={edicaoEmentaids.length === 0}
                                                    textoVazio="Escolha antes uma ementa." />
                                            </div>
                                            <div class="gs-pl-ed-grupo">
                                                <label class="sys-label" for={`gs-pl-ed-av-${topico.sectionid}-${eventoid}`}>Avaliação da unidade</label>
                                                <select id={`gs-pl-ed-av-${topico.sectionid}-${eventoid}`} class="sys-selecao"
                                                    value={edicaoAvaliacaoid}
                                                    onchange={(e) => trocarAvaliacaoEdicao(Number(e.currentTarget.value))}
                                                    disabled={opcoesAvaliacoes.length === 0}>
                                                    <option value={0}>
                                                        {opcoesAvaliacoes.length === 0 ? 'Nenhuma avaliação cadastrada.' : 'Sem avaliação'}
                                                    </option>
                                                    {#each opcoesAvaliacoes as av (av.id)}
                                                        <option value={av.id}>{av.nome}</option>
                                                    {/each}
                                                </select>
                                            </div>
                                            <div class="gs-pl-ed-editor-acoes">
                                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                    disabled={salvando} onclick={fecharEdicao}>Cancelar</button>
                                                <button type="submit" class="sys-botao sys-botao-primario sys-botao-xs"
                                                    disabled={salvando}>
                                                    Salvar escolha da instrução
                                                </button>
                                            </div>
                                        </form>
                                    {/if}
                                </li>
                        {/each}
                    </ul>
                </details>
            {/each}
        {/if}
    </section>

    <div class="gs-pl-ed-acoes">
        <p class="sys-muted">
            {totalNoPlano} instrução(ões) no plano · {topicosAlterados.length} tópico(s) com
            {alterado ? 'alterações não salvas' : 'sem alterações'}
        </p>
        <div class="gs-pl-ed-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={!alterado || salvando}
                onclick={carregarRascunho}>Desfazer</button>
            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                disabled={!alterado || salvando} aria-busy={salvando}
                onclick={() => (confirmando = true)}>Salvar cronograma</button>
        </div>
    </div>
{/if}

<DialogoConfirmacao aberto={confirmando} titulo="Salvar o cronograma de aprendizagem"
    mensagem={`Gravar ${totalNoPlano} instrução(ões) em ${topicosAlterados.length} tópico(s) com as metodologias, ementas, conteúdos e avaliações do plano? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmando = false)} />

<style>
    .gs-pl-ed-filtros {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        padding: 0.1rem 0 0.6rem;
    }
    .gs-pl-ed-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
    .gs-pl-ed-chip {
        padding: 0.2rem 0.65rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        font-size: 0.8rem;
        cursor: pointer;
    }
    .gs-pl-ed-chip:hover {
        border-color: var(--color-primary-700);
    }
    .gs-pl-ed-chip[aria-pressed='true'] {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: var(--color-primary-content);
    }
    .gs-pl-ed {
        display: grid;
        grid-template-columns: minmax(0, 12rem) minmax(0, 1fr) minmax(0, 1.1fr);
        gap: 0.9rem;
        align-items: start;
        min-width: 0;
    }
    .gs-pl-ed-coluna {
        display: grid;
        gap: 0.5rem;
        align-content: start;
        min-width: 0;
    }
    .gs-pl-ed-titulo {
        margin: 0;
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-pl-ed-curso {
        margin: 0.25rem 0 0;
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--color-primary-700);
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-lista-topicos {
        display: grid;
        gap: 0.15rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-pl-ed-topico {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        width: 100%;
        padding: 0.35rem 0.45rem;
        border: 1px solid transparent;
        border-radius: var(--sys-raio);
        color: var(--sys-texto);
        font-size: 0.88rem;
        cursor: pointer;
    }
    .gs-pl-ed-topico:hover {
        background: var(--sys-fundo-subtil);
    }
    .gs-pl-ed-topico-ativo {
        border-color: var(--color-primary-700);
        background: var(--sys-fundo-subtil);
    }
    .gs-pl-ed-topico input {
        flex: 0 0 auto;
        margin: 0;
    }
    .gs-pl-ed-topico-num {
        min-width: 1.35rem;
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }
    .gs-pl-ed-topico-nome {
        flex: 1 1 auto;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-legenda {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        margin: 0;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }
    .gs-pl-ed-legenda-marca {
        display: inline-block;
        width: 0.7rem;
        height: 0.7rem;
        background: var(--sys-dark);
    }
    .gs-pl-ed-legenda-plano {
        background: var(--color-success);
    }
    .gs-pl-ed-escolhas {
        display: grid;
        gap: 0.45rem;
    }
    .gs-pl-ed-resumo {
        margin: 0;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }
    .gs-pl-ed-aplicado {
        margin: 0;
        padding: 0.35rem 0.55rem;
        border-inline-start: 3px solid var(--color-success);
        background: var(--sys-fundo-subtil);
        font-size: 0.8rem;
    }
    .gs-pl-ed-lista-eventos {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-pl-ed-mini {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: start;
        gap: 0.4rem;
        min-width: 0;
        padding: 0.4rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-inline-start: 3px solid var(--color-primary-700);
        background: var(--sys-superficie);
    }
    .gs-pl-ed-mini-acoes {
        display: flex;
        align-items: center;
        gap: 0.25rem;
    }
    /* Edição no lugar das escolhas de um evento, sem reaplicar os demais. */
    .gs-pl-ed-editor {
        grid-column: 1 / -1;
        display: grid;
        gap: 0.45rem;
        min-width: 0;
        padding-top: 0.4rem;
        border-top: 1px dashed var(--color-base-300);
    }
    .gs-pl-ed-editor-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.4rem;
    }
    .gs-pl-ed-mini-texto {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
        font-size: 0.8rem;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-mini-metodos {
        font-size: 0.78rem;
        color: var(--sys-brand);
    }
    .gs-pl-ed-remover {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.5rem;
        height: 1.5rem;
        padding: 0;
        border: 0;
        background: transparent;
        color: var(--sys-muted);
        font-size: 1rem;
        line-height: 1;
        cursor: pointer;
    }
    .gs-pl-ed-remover:hover {
        background: var(--color-base-200);
        color: var(--color-error);
    }
    .gs-pl-ed-plano {
        display: grid;
        gap: 0.5rem;
        margin-top: 0.9rem;
        min-width: 0;
    }
    .gs-pl-ed-detalhe {
        border: 1px solid var(--color-base-300);
        padding: 0.35rem 0.6rem;
        background: var(--sys-superficie);
    }
    .gs-pl-ed-detalhe summary {
        cursor: pointer;
        font-size: 0.82rem;
        font-weight: 600;
    }
    .gs-pl-ed-detalhe .gs-pl-ed-lista-eventos {
        margin-top: 0.4rem;
    }
    .gs-pl-ed-dia-titulo {
        margin: 0;
        padding-bottom: 0.35rem;
        border-bottom: 1px solid var(--color-base-300);
        font-size: 0.95rem;
        font-weight: 700;
    }
    .gs-pl-ed-evento {
        display: grid;
        gap: 0.45rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-superficie);
    }
    /* Evento já registrado no plano: faixa verde (a marcação, azul, prevalece). */
    .gs-pl-ed-evento-noplano {
        border-inline-start: 3px solid var(--color-success);
    }
    .gs-pl-ed-evento-marcado {
        border-inline-start: 3px solid var(--color-primary-700);
    }
    .gs-pl-ed-evento-cabecalho {
        display: flex;
        align-items: flex-start;
        gap: 0.55rem;
        padding: 0.5rem 0.6rem;
        cursor: pointer;
    }
    .gs-pl-ed-evento-cabecalho input {
        margin-top: 0.2rem;
        flex: 0 0 auto;
    }
    .gs-pl-ed-evento-hora {
        flex: 0 0 auto;
        font-size: 0.85rem;
        font-variant-numeric: tabular-nums;
        font-weight: 600;
        white-space: nowrap;
    }
    .gs-pl-ed-evento-texto {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
        font-size: 0.85rem;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-evento-unidade {
        justify-self: start;
    }
    .gs-pl-ed-evento-plano {
        margin: 0;
        padding: 0 0.6rem 0.5rem 2.1rem;
        font-size: 0.78rem;
        color: var(--sys-muted);
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-grupo {
        display: grid;
        gap: 0.3rem;
        padding: 0.45rem 0.55rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
    }
    /* O rótulo do seletor múltiplo é o título do grupo (caixa alta). */
    .gs-pl-ed-grupo :global(.sys-label) {
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    /* Marcação de eventos de vários dias, que o Aplicar leva de uma vez. */
    .gs-pl-ed-marcados {
        display: grid;
        gap: 0.4rem;
        min-width: 0;
        padding-top: 0.5rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-pl-ed-marcados-resumo {
        margin: 0;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }
    .gs-pl-ed-marcados-lista {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        max-height: 12rem;
        overflow: auto;
        list-style: none;
    }
    .gs-pl-ed-marcados-dia {
        display: grid;
        gap: 0.2rem;
        min-width: 0;
    }
    .gs-pl-ed-marcados-data {
        margin: 0;
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--sys-brand);
    }
    .gs-pl-ed-chip-marcado {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        max-width: 100%;
        overflow-wrap: anywhere;
        text-align: start;
    }
    .gs-pl-ed-aplicar {
        justify-self: start;
    }
    .gs-pl-ed-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-top: 0.75rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-pl-ed-acoes p {
        margin: 0;
        font-size: 0.8rem;
    }
    .gs-pl-ed-botoes {
        display: flex;
        gap: 0.5rem;
    }
    /* Telas estreitas: as três colunas empilham na ordem tópicos → escolhas → dia. */
    @media (max-width: 860px) {
        .gs-pl-ed {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>