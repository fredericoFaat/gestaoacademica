<script lang="ts">
    import PainelServico from './PainelServico.svelte';
    /**
     * Diário de rotina (§11), montado pela matriz agenda × evento.
     *
     * 1. **Modalidade de fluxo** (com a prévia da fila).
     * 2. **Eventos da programação**: o curso acadêmico; escolhido o curso, **todas as
     *    agendas dele** ficam marcadas (sem alterar a escolha) e a matriz agenda ×
     *    evento delas mostra a semana — só os **dias** são marcados (a caixa de cada
     *    dia), não os eventos. No fim do card, **Abrir diário de rotina**.
     * 3. O **modal Diário de rotina**: um ou mais registros, cada um com uma ou mais
     *    legendas da modalidade de legenda **Registros de rotina**, a descrição e,
     *    opcionalmente, a turma do curso, as subturmas herdadas da turma e as
     *    unidades didáticas do currículo do vínculo do curso que cita a turma. No fim,
     *    **Limpar** e **Encaminhar diário**.
     *
     * O discente recebe do servidor só os cursos e as turmas de que faz parte
     * (`rotina_dados`), e o servidor revalida tudo em `rotinas::salvar()`.
     */
    import {
        BookOpenOutline,
        CalendarEditOutline,
        ChevronDownOutline,
        ClipboardCheckOutline,
        CloseOutline,
        PlusOutline,
    } from 'flowbite-svelte-icons';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { hojeInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { Agenda, DetalheRotina, HorarioModalidade, ModalidadeRotina, Opcao, TipoFluxo } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import MatrizSelecaoEventos from './programacao/MatrizSelecaoEventos.svelte';
    import AvisoSemPlano from './programacao/AvisoSemPlano.svelte';

    type CursoRotina = Opcao & { sigla: string; turmas: Opcao[] };
    type LegendaRotina = { id: number; title: string; sigla: string; description: string };
    type OpcoesTurma = { subturmas: Opcao[]; unidades: Opcao[] };
    /** Registro em edição no modal (a chave só identifica a linha). */
    type RegistroForm = {
        chave: number;
        legendaids: number[];
        descricao: string;
        turmaid: number;
        subturmaids: number[];
        unidadeids: number[];
    };

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
        diaInicial = null,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Diário carregado pela lista: o formulário abre em edição. */
        registro?: DetalheRotina | null;
        aoCancelar?: () => void;
        /**
         * Dia de instruções do Cronograma de aprendizagem ("Novo diário de rotina"): o
         * curso acadêmico da agenda do evento e o dia já marcado na matriz.
         */
        diaInicial?: { agendaid: number; data: string } | null;
    } = $props();

    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    let codigo = $state('');
    let tipos = $state<TipoFluxo[]>([]);
    let cursos = $state<CursoRotina[]>([]);
    let legendas = $state<LegendaRotina[]>([]);
    // Título da modalidade de legenda encontrada ('' = não existe).
    let categoria = $state('');
    // Discente: o servidor já recortou as turmas às dele.
    let restrito = $state(false);
    // Agendas e modalidades de horário da Programação (linhas e tempos da matriz).
    let agendas = $state<Agenda[]>([]);
    let modalidades = $state<HorarioModalidade[]>([]);
    let tipoid = $state(0);
    // Modalidade de diário de rotina (§11): o diário herda dela a modalidade de fluxo
    // e a check-list. A lista é só a que o perfil alcança (`rotina_dados`).
    let modalidadesRotina = $state<ModalidadeRotina[]>([]);
    let modalidadeid = $state(0);
    let cursoid = $state(0);
    // Dia da matriz (a semana mostrada) e os dias marcados para o diário.
    let dia = $state(hojeInputData());
    let diasMarcados = $state<string[]>([]);
    // Um diário de rotina por dia no curso acadêmico: os dias já com diário (fora o
    // próprio, na edição) não podem ser marcados. O servidor reforça.
    let diasOcupados = $state<Record<string, string[]>>({});
    let diasBloqueados = $derived.by(() => {
        const proprios = new Set(registro?.dias ?? []);
        return (diasOcupados[String(cursoid)] ?? []).filter((d) => !proprios.has(d));
    });
    let proximaChave = 1;
    let registros = $state<RegistroForm[]>([]);
    // Subturmas e unidades por turma, lidas sob demanda (chave `curso|turma`).
    let opcoes = $state<Record<string, OpcoesTurma>>({});
    // Modal "Diário de rotina": <dialog> nativo dentro do <form> (o Encaminhar é o submit).
    let modalAberto = $state(false);
    let dialogo = $state<HTMLDialogElement>();
    let botaoAbrir = $state<HTMLButtonElement>();

    let editandoId = $derived(registro?.id ?? 0);
    let modalidadeSelecionada = $derived(
        modalidadesRotina.find((modalidade) => Number(modalidade.id) === Number(modalidadeid)) ?? null,
    );
    // O fluxo mostrado é o da modalidade escolhida; na edição, o gravado no diário.
    let tipoSelecionado = $derived(modalidadeSelecionada
        ? { id: modalidadeSelecionada.tipoid, title: modalidadeSelecionada.tiponome,
            tarefas: modalidadeSelecionada.tarefas } as unknown as TipoFluxo
        : (tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null));
    let cursoSelecionado = $derived(cursos.find((curso) => curso.id === cursoid) ?? null);
    let opcoesLegenda = $derived(legendas.map((legenda) => ({
        id: legenda.id,
        nome: legenda.sigla ? `${legenda.title} — ${legenda.sigla}` : legenda.title,
    })));
    // Todas as agendas do curso escolhido: a escolha é fixa (as linhas da matriz).
    let agendasDoCurso = $derived(cursoid > 0
        ? agendas.filter((agenda) => Number(agenda.cursoid ?? 0) === cursoid)
        : []);
    let agendaids = $derived(agendasDoCurso.map((agenda) => Number(agenda.id)));
    let opcoesAgendas = $derived(agendasDoCurso.map((agenda) => ({
        id: Number(agenda.id), nome: agenda.title || agenda.name || `Agenda ${agenda.id}`,
    })));

    function novoRegistro(): RegistroForm {
        return { chave: proximaChave++, legendaids: [], descricao: '', turmaid: 0, subturmaids: [], unidadeids: [] };
    }

    function diaCurto(iso: string): string {
        return `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}`;
    }

    onMount(async () => {
        const [d, c, p] = await Promise.all([
            operationApi<{
                cursos: CursoRotina[]; tipos: TipoFluxo[]; legendas: LegendaRotina[];
                modalidades?: ModalidadeRotina[]; categoria: string; restrito: boolean;
                diasocupados?: Record<string, string[]>;
            }>(config.apiUrl, config.sesskey, 'rotina_dados'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'rotina_proximo_codigo'),
            operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[] }>(config.apiUrl, config.sesskey,
                'programacao_listar'),
        ]);
        carregando = false;
        if (!d.ok) {
            erro = d.error;
            return;
        }
        cursos = d.cursos.map((curso) => ({
            ...curso,
            id: Number(curso.id),
            turmas: curso.turmas.map((turma) => ({ id: Number(turma.id), nome: turma.nome })),
        }));
        tipos = d.tipos.map((tipo) => ({ ...tipo, id: Number(tipo.id) }));
        modalidadesRotina = (d.modalidades ?? []).map((modalidade) => ({ ...modalidade, id: Number(modalidade.id) }));
        legendas = d.legendas.map((legenda) => ({ ...legenda, id: Number(legenda.id) }));
        categoria = d.categoria;
        restrito = d.restrito;
        diasOcupados = d.diasocupados ?? {};
        if (p.ok) {
            agendas = p.agendas.map((agenda) => ({ ...agenda, id: Number(agenda.id) }));
            modalidades = p.modalidades ?? [];
        }
        if (registro) {
            codigo = registro.title;
            tipoid = Number(registro.tipoid);
            modalidadeid = Number(registro.modalidadeid ?? 0);
            cursoid = Number(registro.cursoid);
            diasMarcados = [...(registro.dias ?? [])];
            if (diasMarcados.length > 0) dia = diasMarcados[0];
            registros = registro.registros.map((item) => ({
                chave: proximaChave++,
                legendaids: (item.legendaids?.length ? item.legendaids : [item.legendaid]).map(Number).filter((id) => id > 0),
                descricao: item.descricao,
                turmaid: Number(item.turmaid),
                subturmaids: item.subturmaids.map(Number),
                unidadeids: item.unidadeids.map(Number),
            }));
            for (const item of registros) {
                if (item.turmaid > 0) void carregarOpcoes(item.turmaid);
            }
        } else {
            if (c?.ok) codigo = c.codigo;
            registros = [novoRegistro()];
            if (diaInicial) aplicarDiaInicial(diaInicial);
        }
    });

    /**
     * Dia pedido pelo Cronograma de aprendizagem: escolhe o curso acadêmico da agenda do
     * evento (se o perfil o alcança) e marca o dia na matriz. A modalidade continua
     * sendo escolhida pelo usuário; a matriz aparece já no curso e no dia.
     */
    function aplicarDiaInicial(pedido: { agendaid: number; data: string }): void {
        const agenda = agendas.find((item) => Number(item.id) === Number(pedido.agendaid));
        const curso = Number(agenda?.cursoid ?? 0);
        if (!curso || !cursos.some((item) => item.id === curso)) {
            erro = 'O curso acadêmico da instrução não está disponível para o seu perfil no diário de rotina.';
            return;
        }
        cursoid = curso;
        dia = pedido.data;
        diasMarcados = [pedido.data];
    }

    // O <dialog> nativo é a camada modal: showModal/close seguem o estado.
    $effect(() => {
        if (!dialogo) return;
        if (modalAberto && !dialogo.open) dialogo.showModal();
        if (!modalAberto && dialogo.open) dialogo.close();
    });

    async function abrirModal(): Promise<void> {
        erro = '';
        modalAberto = true;
    }

    async function fecharModal(): Promise<void> {
        modalAberto = false;
        await tick();
        botaoAbrir?.focus();
    }

    /** Subturmas e unidades didáticas da turma no curso escolhido (com cache). */
    async function carregarOpcoes(turmaid: number): Promise<void> {
        const chave = `${cursoid}|${turmaid}`;
        if (opcoes[chave]) return;
        const r = await operationApi<{ subturmas: Opcao[]; unidades: (Opcao & { sigla?: string })[] }>(
            config.apiUrl, config.sesskey, 'rotina_opcoes_turma', { cursoid, turmaid });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        opcoes = {
            ...opcoes,
            [chave]: {
                subturmas: r.subturmas.map((s) => ({ id: Number(s.id), nome: s.nome })),
                unidades: r.unidades.map((u) => ({
                    id: Number(u.id), nome: u.sigla && u.sigla !== u.nome ? `${u.nome} (${u.sigla})` : u.nome,
                })),
            },
        };
    }

    function opcoesDe(item: RegistroForm): OpcoesTurma {
        return opcoes[`${cursoid}|${item.turmaid}`] ?? { subturmas: [], unidades: [] };
    }

    /** Trocar o curso troca as agendas, limpa os dias e as turmas dos registros. */
    function trocarCurso(id: number): void {
        cursoid = id;
        diasMarcados = [];
        registros = registros.map((item) => ({ ...item, turmaid: 0, subturmaids: [], unidadeids: [] }));
    }

    /** Trocar a turma limpa as subturmas e as unidades (vêm dela) e lê as novas. */
    function trocarTurma(item: RegistroForm, turmaid: number): void {
        item.turmaid = turmaid;
        item.subturmaids = [];
        item.unidadeids = [];
        if (turmaid > 0) void carregarOpcoes(turmaid);
    }

    function acrescentar(): void {
        registros = [...registros, novoRegistro()];
    }

    function remover(chave: number): void {
        registros = registros.filter((item) => item.chave !== chave);
    }

    /** Limpar do modal: os registros voltam a um em branco (os dias ficam). */
    function limparRegistros(): void {
        erro = '';
        registros = [novoRegistro()];
    }

    /** Valida o que o navegador não confere e abre a confirmação (§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!categoria) {
            erro = 'A modalidade de legenda "Registros de rotina" não existe.';
            return;
        }
        if (!editandoId && !modalidadeid) {
            erro = 'Escolha a modalidade de diário de rotina.';
            return;
        }
        if (!cursoid) {
            erro = 'Escolha o curso acadêmico.';
            return;
        }
        if (diasMarcados.length === 0) {
            erro = 'Marque ao menos um dia na matriz agenda × evento.';
            return;
        }
        if (registros.length === 0) {
            erro = 'Acrescente ao menos um registro.';
            return;
        }
        const semLegenda = registros.findIndex((item) => item.legendaids.length === 0);
        if (semLegenda >= 0) {
            erro = `Escolha ao menos uma legenda no registro ${semLegenda + 1}.`;
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'rotina_salvar', {
            id: editandoId,
            title: codigo.trim(),
            // O servidor deriva o fluxo e a check-list da modalidade escolhida.
            modalidadeid,
            tipoid: modalidadeSelecionada ? Number(modalidadeSelecionada.tipoid) : tipoid,
            cursoid,
            dias: diasMarcados,
            registros: registros.map((item) => ({
                legendaids: item.legendaids,
                descricao: item.descricao,
                turmaid: item.turmaid,
                subturmaids: item.turmaid > 0 ? item.subturmaids : [],
                unidadeids: item.turmaid > 0 ? item.unidadeids : [],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        modalAberto = false;
        if (editandoId) {
            aoSalvo('Diário de rotina atualizado.');
            return;
        }
        aoSalvo('Diário de rotina encaminhado para a primeira tarefa do fluxo.');
        await reiniciar();
    }

    /** O drawer não fecha depois de gravar (§12): o formulário volta ao início. */
    async function reiniciar(): Promise<void> {
        erro = '';
        tipoid = 0;
        modalidadeid = 0;
        cursoid = 0;
        diasMarcados = [];
        registros = [novoRegistro()];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'rotina_proximo_codigo');
        if (c.ok) codigo = c.codigo;
        else aoErro(c.error);
    }
</script>

<div class="gs-acesso">
    <!-- Moldura do formato de curso Moderno (PainelServico, gs-md-*): o título e o
         Voltar no cabeçalho azul-marinho; o formulário do serviço no corpo. -->
    <PainelServico idTitulo="gs-rt-titulo">
    {#snippet icone()}<CalendarEditOutline />{/snippet}
    {#snippet titulo()}{editandoId ? 'Editar: Diário de rotina' : 'Diário de rotina'}{/snippet}

    {#if erro && !modalAberto}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <AvisoEdicao {registro} />
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if !categoria}
        <!-- Sem a modalidade de legenda não há o que escolher nos registros. -->
        <Alerta tom="aviso" papel="status">
            A modalidade de legenda <strong>Registros de rotina</strong> não existe. Cadastre-a em
            <strong>Modalidade de legenda</strong> (e as legendas dela) antes de montar o diário de rotina.
        </Alerta>
    {:else if modalidadesRotina.length === 0 && !editandoId}
        <p class="sys-vazio">
            Cadastre uma <strong>modalidade de diário de rotina</strong> (atalho <strong>Modalidade de diário
            de rotina</strong>, com a modalidade de fluxo e a check-list) antes de montar o diário.
        </p>
    {:else}
        {#if legendas.length === 0}
            <Alerta tom="aviso" papel="status">
                Nenhuma legenda cadastrada na modalidade de legenda <strong>{categoria}</strong>.
                Cadastre as legendas antes de montar o diário de rotina.
            </Alerta>
        {/if}
        <form class="gs-acesso-form" aria-labelledby="gs-rt-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de diário de rotina
                </legend>
                <label class="sys-label" for="gs-rt-modalidade">Modalidade de diário de rotina</label>
                {#if editandoId > 0 && !modalidadeSelecionada}
                    <!-- Diário anterior às modalidades: só a modalidade de fluxo gravada. -->
                    <p>{tipoSelecionado?.title ?? 'Modalidade de fluxo gravada'}</p>
                {:else}
                    <select id="gs-rt-modalidade" class="sys-selecao" required bind:value={modalidadeid}
                        disabled={editandoId > 0}>
                        <option value={0}>Selecione a modalidade de diário de rotina…</option>
                        {#each modalidadesRotina as modalidade (modalidade.id)}
                            <option value={Number(modalidade.id)}>{modalidade.title}</option>
                        {/each}
                    </select>
                {/if}
                {#if editandoId}
                    <p class="sys-muted">A modalidade, o fluxo e a check-list já copiados são preservados na edição.</p>
                {/if}
                {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                        rotulo={`Fluxo herdado da modalidade de fluxo “${tipoSelecionado.title}”`} />
                {/if}
                <!-- A check-list herdada fica no modal "Diário de rotina", como no Novo aviso. -->
            </fieldset>

            <!-- Os cards aparecem em sequência: a matriz só depois da modalidade escolhida. -->
            {#if modalidadeid > 0 || editandoId > 0}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Eventos da programação
                </legend>
                <label class="sys-label" for="gs-rt-curso">Curso acadêmico</label>
                <select id="gs-rt-curso" class="sys-selecao" required value={cursoid}
                    onchange={(evento) => trocarCurso(Number(evento.currentTarget.value))}>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as curso (curso.id)}
                        <option value={curso.id}>{curso.nome}</option>
                    {/each}
                </select>
                {#if cursos.length === 0}
                    <p class="sys-muted">
                        {restrito
                            ? 'Você não faz parte de nenhuma turma vinculada a um curso acadêmico.'
                            : 'Nenhum curso acadêmico tem turma vinculada.'}
                    </p>
                {:else if restrito}
                    <p class="sys-muted">Como discente, você vê só os cursos e as turmas de que faz parte.</p>
                {/if}

                {#if cursoid > 0}
                    <!-- Todas as agendas do curso, marcadas e sem alteração: são as linhas da matriz. -->
                    <MultiSelect rotulo="Agendas da programação do curso" opcoes={opcoesAgendas}
                        selecionados={agendaids} desabilitado
                        textoVazio="O curso não tem agenda na programação." />
                    {#if agendasDoCurso.length === 0}
                        <Alerta tom="aviso" papel="status">
                            O curso escolhido não tem agenda na Programação: cadastre uma agenda com este
                            curso acadêmico para marcar os dias do diário.
                        </Alerta>
                    {:else}
                        <MatrizSelecaoEventos {config} id="gs-rt-matriz" {agendaids} {agendas} {modalidades}
                            bind:dia selecaoDias bind:diasMarcados {diasBloqueados}
                            motivoDiaBloqueado="já tem diário de rotina neste curso"
                            selecionados={[]} podeSelecionar={() => false} aoAlternar={() => {}}
                            mostrarSelecionados={false} aoErro={(mensagem) => (erro = mensagem)}
                            descricao="Marque os dias do diário na caixa de cada dia; os eventos são só referência.">
                            <!-- Fim do card da matriz: os dias marcados e o botão do modal. -->
                            <div class="gs-rt-dias">
                                <p class="sys-muted" role="status">
                                    {diasMarcados.length === 0
                                        ? 'Nenhum dia marcado.'
                                        : `${diasMarcados.length} dia(s) marcado(s): ${diasMarcados.map(diaCurto).join(', ')}`}
                                </p>
                                <button type="button" class="sys-botao sys-botao-primario" bind:this={botaoAbrir}
                                    disabled={diasMarcados.length === 0} onclick={() => void abrirModal()}>
                                    Abrir diário de rotina
                                </button>
                            </div>
                            <!-- Evento cuja unidade ainda não tem cronograma de aprendizagem:
                                 o aviso e o atalho abrem o serviço já na unidade. -->
                            {#snippet avisoEvento(evento)}
                                {#if evento.planomotivo === 'unidade'}
                                    <!-- O botão compacto da Programação: o card já é a moldura do evento. -->
                                    <AvisoSemPlano compacto unidadeid={evento.unidadeids[0] ?? 0}
                                        eventoids={[evento.id]} />
                                {/if}
                            {/snippet}
                        </MatrizSelecaoEventos>
                    {/if}
                {/if}
            </fieldset>
            {/if}

            {#if cursoid > 0 && diasMarcados.length > 0}
            <!-- Desenho do modal de Novo formulário (gs-fm-*): ícone e Fechar com X,
                 bloco numerado com a linha até a borda e um card por registro. -->
            <dialog class="sys-caixa-dialogo gs-modal-rotina" aria-labelledby="gs-rt-modal-titulo"
                bind:this={dialogo}
                oncancel={(evento) => {
                    evento.preventDefault();
                    void fecharModal();
                }}>
                <div class="sys-painel-cabecalho">
                    <div class="sys-faixa-escura">
                        <h2 id="gs-rt-modal-titulo" class="gs-fm-titulo">
                            <span class="gs-fm-icone" aria-hidden="true"><CalendarEditOutline /></span>
                            Diário de rotina
                        </h2>
                    </div>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-fm-fechar"
                        onclick={() => void fecharModal()}>Fechar <CloseOutline /></button>
                </div>
                <div class="sys-cartao-corpo sys-dialogo-corpo gs-rt-modal-corpo">
                    {#if erro}
                        <!-- O erro também aparece aqui: o formulário fica atrás do modal (§7). -->
                        <Alerta tom="erro" papel="alert">{erro}</Alerta>
                    {/if}
                    <p class="sys-muted">
                        {cursoSelecionado?.nome ?? ''} · {diasMarcados.length} dia(s): {diasMarcados.map(diaCurto).join(', ')}
                    </p>

                    <fieldset class="gs-acesso-bloco gs-if-bloco">
                        <legend class="gs-acesso-legenda gs-if-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">3</span>
                            <span>Registros ({registros.length})</span>
                        </legend>

                        <!-- Check-list herdada da modalidade de diário de rotina: somente
                             leitura; copiada no encaminhamento e marcada pelo analista (§11). -->
                        <section class="gs-fm-checklist" aria-labelledby="gs-rt-checklist-titulo">
                            <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                            <div class="gs-fm-checklist-texto">
                                {#if editandoId > 0}
                                    <h3 id="gs-rt-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                                    <p class="sys-muted">A check-list já copiada para o diário é preservada na edição.</p>
                                {:else if modalidadeSelecionada && modalidadeSelecionada.checklistitens.length > 0}
                                    <h3 id="gs-rt-checklist-titulo" class="gs-fm-checklist-titulo">
                                        Check-list herdada{modalidadeSelecionada.checklistnome
                                            ? ` “${modalidadeSelecionada.checklistnome}”` : ''}
                                    </h3>
                                    <ol class="gs-fm-checklist-lista">
                                        {#each modalidadeSelecionada.checklistitens as item (item.ordem)}
                                            <li>{item.texto}</li>
                                        {/each}
                                    </ol>
                                {:else}
                                    <h3 id="gs-rt-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                                    <p class="sys-muted">A modalidade de diário de rotina escolhida não tem check-list.</p>
                                {/if}
                            </div>
                        </section>

                        <ol class="gs-rt-registros">
                            {#each registros as item, indice (item.chave)}
                                <li class="gs-fm-coluna">
                                    <h3 class="gs-fm-coluna-cabecalho" id={`gs-rt-registro-${item.chave}`}>
                                        <span class="gs-fm-coluna-icone" aria-hidden="true"><BookOpenOutline /></span>
                                        Registro {indice + 1}
                                    </h3>
                                    <div class="gs-fm-coluna-corpo">
                                        <MultiSelect rotulo={`Legendas (${categoria})`} opcoes={opcoesLegenda}
                                            bind:selecionados={item.legendaids}
                                            textoVazio="Nenhuma legenda cadastrada." />
                                        <label class="sys-label" for={`gs-rt-descricao-${item.chave}`}>
                                            Descrição (opcional)
                                        </label>
                                        <textarea id={`gs-rt-descricao-${item.chave}`} class="sys-area-texto" rows="3"
                                            bind:value={item.descricao}></textarea>

                                        <label class="sys-label" for={`gs-rt-turma-${item.chave}`}>Turma (opcional)</label>
                                        <select id={`gs-rt-turma-${item.chave}`} class="sys-selecao" value={item.turmaid}
                                            onchange={(evento) => trocarTurma(item, Number(evento.currentTarget.value))}>
                                            <option value={0}>Sem turma</option>
                                            {#each cursoSelecionado?.turmas ?? [] as turma (turma.id)}
                                                <option value={turma.id}>{turma.nome}</option>
                                            {/each}
                                        </select>
                                        {#if item.turmaid > 0}
                                            <MultiSelect rotulo="Subturmas da turma (opcional)" opcoes={opcoesDe(item).subturmas}
                                                bind:selecionados={item.subturmaids} textoVazio="A turma não tem subturmas." />
                                            <MultiSelect rotulo="Unidades didáticas do currículo (opcional)"
                                                opcoes={opcoesDe(item).unidades} bind:selecionados={item.unidadeids}
                                                textoVazio="Nenhuma unidade didática no currículo da turma neste curso." />
                                        {/if}
                                        <div class="gs-rt-remover">
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                                                onclick={() => remover(item.chave)} disabled={registros.length === 1}>
                                                Remover registro<span class="sr-only"> {indice + 1}</span>
                                            </button>
                                        </div>
                                    </div>
                                </li>
                            {/each}
                        </ol>
                        <div>
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={acrescentar}>
                                <PlusOutline /> Acrescentar registro
                            </button>
                        </div>
                    </fieldset>

                    <div class="sys-dialogo-rodape gs-fm-rodape">
                        {#if editandoId && aoCancelar}
                            <button type="button" class="sys-botao sys-botao-contorno"
                                onclick={() => { modalAberto = false; aoCancelar(); }}>Cancelar</button>
                        {:else}
                            <button type="button" class="sys-botao sys-botao-contorno" onclick={limparRegistros}>Limpar</button>
                        {/if}
                        <button type="submit" class="sys-botao sys-botao-primario"
                            disabled={salvando || legendas.length === 0} aria-busy={salvando}>
                            {editandoId ? 'Salvar diário' : 'Encaminhar diário'}
                        </button>
                    </div>
                </div>
            </dialog>
            {/if}
        </form>
    {/if}
    </PainelServico>
</div>

<DialogoConfirmacao aberto={confirmar}
    titulo={editandoId ? 'Atualizar diário de rotina' : 'Encaminhar diário de rotina'}
    mensagem={editandoId
        ? `Atualizar o diário de rotina com ${registros.length} registro(s) em ${diasMarcados.length} dia(s)? O fluxo já copiado é preservado e a ação será registrada no histórico de auditoria.`
        : `Encaminhar o diário de rotina, com ${registros.length} registro(s) em ${diasMarcados.length} dia(s), ao fluxo da modalidade escolhida? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={editandoId ? 'Atualizar' : 'Encaminhar'}
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)}>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-rt-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Diário_de_rotina_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-rt-dias {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-rt-dias p {
        margin: 0;
    }
    .gs-rt-registros {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.75rem;
    }
    .gs-rt-remover {
        display: flex;
        justify-content: flex-end;
    }
    .gs-rt-modal-corpo {
        gap: 1.25rem;
    }
    /* Modal do diário: a largura do Novo formulário; o conteúdo rola por dentro. */
    .gs-modal-rotina {
        width: min(1120px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
</style>
