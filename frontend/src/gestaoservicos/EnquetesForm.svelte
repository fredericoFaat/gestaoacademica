<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Coorte, DetalheEnquete, Usuario } from './types';
    import MultiSelect from './MultiSelect.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    // A etapa fica no App (bindable) para a sidebar Cadastrados saber qual lista mostrar.
    // As etapas e a navegação Voltar/Próximo ficam no shell do drawer.
    type Entidade = 'tipo' | 'modelo' | 'enquete';
    /** Tarefa da fila do tipo: análise (em ordem) ou arquivamento (sempre a última). */
    type TipoTarefa = 'analise' | 'arquivamento';
    type Tarefa = { tipo: TipoTarefa; userid: number };
    let {
        config,
        aoSalvo,
        entidade = $bindable('tipo'),
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        entidade?: Entidade;
        /** Registro em edição carregado pela lista (Editar); nulo cria um novo. */
        registro?: DetalheEnquete | null;
        aoCancelar?: () => void;
    } = $props();

    // Modelo: nome, código TMEQ e perguntas. Perguntas têm tipo e enunciado; alternativas só nos tipos que pedem.
    type TipoPergunta = 'curta' | 'longa' | 'alternativas5' | 'numerica' | 'escala10' | 'likert5';
    const rotulosPergunta: Record<TipoPergunta, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Entrada numérica',
        escala10: 'Pontuação de 1 a 10',
        likert5: 'Likert 5',
    };
    let nomeModelo = $state('');
    let codigoModelo = $state('');
    let descricaoModelo = $state('');
    let perguntas = $state<{ tipo: TipoPergunta; enunciado: string; alternativas: string[] }[]>([]);
    let tipoNova = $state<TipoPergunta>('curta');

    // Enquete: tipo e modelo (dropdowns, 1 seleção), título, grupos (multiseleção) e datas.
    let tiposLista = $state<{ id: number; name: string; tarefas: Tarefa[] }[]>([]);
    let modelosLista = $state<{ id: number; name: string }[]>([]);
    let gruposLista = $state<{ id: number; nome: string }[]>([]);
    // Detalhes dos grupos selecionados: membros e coortes vêm do snapshot gravado no cadastro do grupo.
    type InfoGrupo = {
        name: string;
        code: string;
        description: string;
        userids: number[];
        cohortids: number[];
    };
    let gruposInfo = $state<Record<number, InfoGrupo>>({});
    let coortesLista = $state<Coorte[]>([]);
    let tipoEnqueteId = $state(0);
    let modeloId = $state(0);
    let tituloEnquete = $state('');
    let gruposSelecionados = $state<number[]>([]);
    let dataInicio = $state('');
    let dataFim = $state('');
    let anonima = $state(false);
    let assinaturaAberta = $state(false);

    // Tipo de enquete: a fila de tarefas substitui o cargo e as listas de analistas/arquivistas.
    let nomeTipo = $state('');
    let codigoTipo = $state('');
    let descricaoTipo = $state('');
    let usuarios = $state<Usuario[]>([]);
    let tarefas = $state<Tarefa[]>([]);
    let tipoNovaTarefa = $state<TipoTarefa>('analise');
    // Enquetes já encaminhadas com o tipo e a fila como está gravada, para avisar
    // que a alteração vale só para as próximas (as atuais mantêm o snapshot).
    let enquetesDoTipo = $state(0);
    let filaOriginal = $state('');

    let erro = $state('');
    let salvando = $state(false);
    // Confirmações do Salvar (§8) para modelo e tipo; a enquete já confirma em assinaturaAberta.
    let confirmacaoModelo = $state(false);
    let confirmacaoTipo = $state(false);

    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{ coortes: Coorte[] }>(config.apiUrl, config.sesskey, 'coortes'),
        ]);
        if (u.ok) {
            // Sem esta lista os selects de responsável pelas tarefas ficariam vazios.
            usuarios = u.usuarios.map((x) => ({ ...x, id: Number(x.id) }));
        }
        if (c.ok) {
            // Nomes das coortes dos grupos selecionados no passo Enquete.
            coortesLista = c.coortes.map((x) => ({ ...x, id: Number(x.id) }));
        }
        await atualizarCodigo();
        await atualizarCodigoModelo();
        await carregarDropdownsEnquete();
    });

    /**
     * Tipos, modelos e grupos para os dropdowns da enquete.
     *
     * Roda no onMount e de novo ao entrar na etapa Enquete, porque o tipo ou o
     * modelo podem ter acabado de ser criados nas etapas anteriores do drawer.
     */
    async function carregarDropdownsEnquete(reaplicar = true): Promise<void> {
        const [en, gr] = await Promise.all([
            operationApi<{
                tipos: { id: number; name: string; tarefas?: { tipo: string; userid: number }[] }[];
                modelos: { id: number; name: string }[];
            }>(
                config.apiUrl, config.sesskey, 'enquete_listar',
            ),
            operationApi<{
                registros: { id: number; name: string; code: string; description: string; userids: string; cohortids: string }[];
            }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'grupo' }),
        ]);
        if (en.ok) {
            // A fila do tipo vem junto: a nova enquete mostra a prévia do fluxo.
            tiposLista = en.tipos.map((t) => ({
                id: Number(t.id),
                name: t.name,
                tarefas: (t.tarefas ?? []).map((tarefa) => ({
                    tipo: tarefa.tipo === 'arquivamento' ? 'arquivamento' : 'analise',
                    userid: Number(tarefa.userid),
                })),
            }));
            modelosLista = en.modelos.map((m) => ({ id: Number(m.id), name: m.name }));
        }
        if (gr.ok) {
            gruposLista = gr.registros.map((g) => ({ id: Number(g.id), nome: g.name }));
            // Guarda os vínculos de cada grupo para mostrar os detalhes sem outra ida ao servidor.
            gruposInfo = Object.fromEntries(gr.registros.map((g) => [Number(g.id), {
                name: g.name,
                code: g.code ?? '',
                description: g.description ?? '',
                userids: idsDoJson(g.userids),
                cohortids: idsDoJson(g.cohortids),
            }]));
        }
        // Os selects só aceitam o valor depois que as opções existem: reaplica a edição aqui.
        if (reaplicar && registro) aplicarRegistro(registro);
    }

    // O drawer mantém o componente montado entre as etapas: sem esta recarga a
    // etapa Enquete continuaria com os tipos e modelos carregados na abertura.
    let dropdownsDaEtapaEnquete = true;
    $effect(() => {
        if (entidade !== 'enquete') {
            dropdownsDaEtapaEnquete = false;
            return;
        }
        if (dropdownsDaEtapaEnquete) return;
        dropdownsDaEtapaEnquete = true;
        // Só atualiza as opções: os campos já preenchidos pelo usuário ficam como estão.
        void carregarDropdownsEnquete(false);
    });

    /** Converte o JSON de ids gravado no grupo em lista de números. */
    function idsDoJson(valor?: string): number[] {
        try {
            const lista = JSON.parse(valor ?? '[]');
            return Array.isArray(lista) ? lista.map(Number).filter((n) => n > 0) : [];
        } catch {
            return [];
        }
    }

    /** Nome do usuário usando a lista já carregada no onMount. */
    function nomeUsuario(id: number): string {
        return usuarios.find((u) => u.id === id)?.nome ?? `Usuário #${id}`;
    }

    /** Nome da coorte usando a lista já carregada no onMount. */
    function nomeCoorte(id: number): string {
        return coortesLista.find((c) => c.id === id)?.nome ?? `Coorte #${id}`;
    }

    // Detalhes dos grupos marcados, na ordem da seleção.
    const gruposDetalhados = $derived(gruposSelecionados.map((id) => ({ id, info: gruposInfo[id] ?? null })));

    /** Converte timestamp em aaaa-mm-dd no fuso do navegador (valor de input type=date). */
    function paraInputData(ts?: number): string {
        if (!ts) return '';
        const d = new Date(ts * 1000);
        const mes = String(d.getMonth() + 1).padStart(2, '0');
        const dia = String(d.getDate()).padStart(2, '0');
        return `${d.getFullYear()}-${mes}-${dia}`;
    }

    /** Preenche a etapa atual com o registro vindo da lista (Editar). */
    function aplicarRegistro(r: DetalheEnquete): void {
        erro = '';
        if (r.entidade === 'tipo') {
            nomeTipo = r.name ?? '';
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigoTipo++;
            codigoTipo = r.code ?? '';
            descricaoTipo = r.description ?? '';
            tarefas = (r.tarefas ?? []).map((tarefa) => ({
                tipo: tarefa.tipo === 'arquivamento' ? 'arquivamento' : 'analise',
                userid: Number(tarefa.userid),
            }));
            enquetesDoTipo = Number(r.enquetes ?? 0);
            filaOriginal = JSON.stringify(tarefas);
            return;
        }
        if (r.entidade === 'modelo') {
            nomeModelo = r.name ?? '';
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigoModelo++;
            codigoModelo = r.code ?? '';
            descricaoModelo = r.description ?? '';
            perguntas = (r.perguntas ?? []).map((p) => ({
                tipo: p.tipo as TipoPergunta,
                enunciado: p.enunciado,
                alternativas: [...(p.alternativas ?? [])],
            }));
            return;
        }
        tituloEnquete = r.name ?? '';
        tipoEnqueteId = Number(r.tipoid ?? 0);
        modeloId = Number(r.modeloid ?? 0);
        gruposSelecionados = (r.groupids ?? []).map(Number);
        dataInicio = paraInputData(r.datainicio);
        dataFim = paraInputData(r.datafim);
        anonima = Boolean(r.anonima);
    }

    // Aplica o registro uma vez por id; a lista só troca o registro ao clicar em Editar.
    let idAplicado = 0;
    $effect(() => {
        const r = registro;
        if (!r || r.id === idAplicado) return;
        idAplicado = r.id;
        aplicarRegistro(r);
    });

    /** Cancela a edição: limpa a etapa, volta ao modo Novo e devolve o registro ao App. */
    function cancelar(): void {
        erro = '';
        idAplicado = 0;
        if (entidade === 'tipo') {
            nomeTipo = '';
            descricaoTipo = '';
            tarefas = [];
            tipoNovaTarefa = 'analise';
            enquetesDoTipo = 0;
            filaOriginal = '';
            void atualizarCodigo();
        } else if (entidade === 'modelo') {
            nomeModelo = '';
            descricaoModelo = '';
            perguntas = [];
            void atualizarCodigoModelo();
        } else {
            tituloEnquete = '';
            tipoEnqueteId = 0;
            modeloId = 0;
            gruposSelecionados = [];
            dataInicio = '';
            dataFim = '';
            anonima = false;
        }
        aoCancelar?.();
    }

    /** Fila válida: pelo menos uma análise, uma de arquivamento e responsável em todas. */
    const tarefasValidas = $derived(
        tarefas.length > 0
        && tarefas.some((tarefa) => tarefa.tipo === 'analise')
        && tarefas.filter((tarefa) => tarefa.tipo === 'arquivamento').length === 1
        && tarefas.every((tarefa) => tarefa.userid > 0),
    );
    /** Depois do arquivamento a fila está fechada: nada entra depois dele. */
    const temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));
    /** O arquivamento é a última tarefa: precisa de ao menos uma análise antes dele. */
    const temAnalise = $derived(tarefas.some((tarefa) => tarefa.tipo === 'analise'));
    /** A fila mudou em relação à que está gravada no tipo. */
    const filaAlterada = $derived(!!registro && entidade === 'tipo' && JSON.stringify(tarefas) !== filaOriginal);

    /** Fila do tipo escolhido, para a prévia do fluxo na nova enquete. */
    const fluxoSelecionado = $derived(tiposLista.find((tipo) => tipo.id === tipoEnqueteId)?.tarefas ?? []);

    /** Adiciona uma tarefa ao fim da fila (o arquivamento encerra a fila). */
    function adicionarTarefa(): void {
        if (temArquivamento) return;
        // O arquivamento encerra a fila: exigir uma análise antes evita uma fila sem começo.
        if (tipoNovaTarefa === 'arquivamento' && !temAnalise) return;
        tarefas = [...tarefas, { tipo: tipoNovaTarefa, userid: 0 }];
    }

    function removerTarefa(indice: number): void {
        tarefas = tarefas.filter((_, i) => i !== indice);
    }

    // Respostas atrasadas do próximo código não podem sobrescrever o código
    // do tipo/modelo que está sendo editado.
    let geracaoCodigoTipo = 0;
    let geracaoCodigoModelo = 0;

    /** Código automático TENQ, editável pelo usuário. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigoTipo;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'enquete_proximo_codigo', { entidade: 'tipo' });
        if (minha !== geracaoCodigoTipo) return;
        if (r.ok) codigoTipo = r.codigo;
    }

    /** Adiciona uma pergunta do tipo escolhido. Alternativas fixas vêm do backend; as de 5 alternativas começam vazias. */
    function adicionarPergunta(): void {
        const alternativas = tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [];
        perguntas = [...perguntas, { tipo: tipoNova, enunciado: '', alternativas }];
    }

    function removerPergunta(indice: number): void {
        perguntas = perguntas.filter((_, i) => i !== indice);
    }

    /** Abre a confirmação do modelo antes de gravar. */
    function pedirConfirmacaoModelo(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        confirmacaoModelo = true;
    }

    async function salvarModelo(): Promise<void> {
        erro = '';
        salvando = true;
        const editando = registro?.entidade === 'modelo';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'modelo',
            ...(editando ? { id: registro!.id } : {}),
            name: nomeModelo,
            code: codigoModelo,
            description: descricaoModelo,
            perguntas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(editando ? 'Modelo de enquete atualizado.' : 'Modelo de enquete salvo.');
        nomeModelo = '';
        descricaoModelo = '';
        perguntas = [];
        await atualizarCodigoModelo();
    }

    /** Pede confirmação antes de encaminhar a enquete (assinatura, §9 do pedido). */
    function pedirAssinatura(evento: SubmitEvent): void {
        evento.preventDefault();
        assinaturaAberta = true;
    }

    /** Grava a enquete depois da confirmação. Na criação, o código é gerado pelo backend (ENQU). */
    async function confirmarEnquete(): Promise<void> {
        assinaturaAberta = false;
        erro = '';
        salvando = true;
        const editando = registro?.entidade === 'enquete';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'enquete',
            ...(editando ? { id: registro!.id } : {}),
            name: tituloEnquete,
            tipoid: tipoEnqueteId,
            modeloid: modeloId,
            groupids: gruposSelecionados,
            datainicio: dataInicio,
            datafim: dataFim,
            anonima,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(editando ? 'Enquete atualizada.' : 'Enquete encaminhada.');
        tituloEnquete = '';
        gruposSelecionados = [];
        dataInicio = '';
        dataFim = '';
        anonima = false;
    }

    /** Código automático TMEQ, editável pelo usuário. */
    async function atualizarCodigoModelo(): Promise<void> {
        const minha = ++geracaoCodigoModelo;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'enquete_proximo_codigo', { entidade: 'modelo' });
        if (minha !== geracaoCodigoModelo) return;
        if (r.ok) codigoModelo = r.codigo;
    }

    /** Abre a confirmação do tipo antes de gravar. */
    function pedirConfirmacaoTipo(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        confirmacaoTipo = true;
    }

    async function salvarTipo(): Promise<void> {
        erro = '';
        salvando = true;
        const editando = registro?.entidade === 'tipo';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'tipo',
            ...(editando ? { id: registro!.id } : {}),
            name: nomeTipo,
            code: codigoTipo,
            description: descricaoTipo,
            tarefas: tarefas.map((tarefa) => ({ tipo: tarefa.tipo, userid: tarefa.userid })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(editando ? 'Tipo de enquete atualizado.' : 'Tipo de enquete salvo.');
        nomeTipo = '';
        descricaoTipo = '';
        tarefas = [];
        tipoNovaTarefa = 'analise';
        enquetesDoTipo = 0;
        filaOriginal = '';
        await atualizarCodigo();
    }

</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {#if entidade === 'enquete'}
            {registro ? 'Editar enquete' : 'Nova enquete'}
        {:else if entidade === 'modelo'}
            {registro ? 'Editar modelo' : 'Novo: Modelo'}
        {:else}
            {registro ? 'Editar tipo' : 'Novo: Tipo'}
        {/if}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if entidade === 'enquete'}
        <form class="gs-campos" onsubmit={pedirAssinatura}>
            <label class="sys-label" for="enq-tipo-sel">Tipo</label>
            <select id="enq-tipo-sel" class="sys-select" required bind:value={tipoEnqueteId} disabled={!!registro}>
                <option value={0} disabled>Escolha um tipo</option>
                {#each tiposLista as t (t.id)}
                    <option value={t.id}>{t.name}</option>
                {/each}
            </select>

            {#if fluxoSelecionado.length}
                <section class="gs-fluxo" aria-label="Fluxo definido pelo tipo de enquete">
                    <p class="sys-label">Fluxo do tipo</p>
                    <ol class="gs-tarefas-lista">
                        {#each fluxoSelecionado as tarefa, i (i)}
                            <li class="gs-tarefa">
                                <span class="sys-badge sys-badge-ghost">{i + 1}</span>
                                <span class="gs-tarefa-tipo">{tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}</span>
                                <span class="sys-muted">{nomeUsuario(tarefa.userid)}</span>
                            </li>
                        {/each}
                    </ol>
                </section>
            {/if}

            <label class="sys-label" for="enq-modelo-sel">Modelo</label>
            <select id="enq-modelo-sel" class="sys-select" required bind:value={modeloId} disabled={!!registro}>
                <option value={0} disabled>Escolha um modelo</option>
                {#each modelosLista as m (m.id)}
                    <option value={m.id}>{m.name}</option>
                {/each}
            </select>

            {#if registro}
                <p class="sys-muted">Tipo, modelo, título e grupos não mudam depois do encaminhamento; ajuste apenas as datas e a identificação.</p>
            {/if}

            <label class="sys-label" for="enq-titulo">Título</label>
            <input id="enq-titulo" class="sys-input" type="text" required bind:value={tituloEnquete} disabled={!!registro} />

            <MultiSelect rotulo="Grupos" opcoes={gruposLista} bind:selecionados={gruposSelecionados}
                textoVazio="Nenhum grupo cadastrado." desabilitado={!!registro} />

            {#if gruposSelecionados.length}
                <section class="gs-grupos-detalhe" aria-label="Detalhes dos grupos selecionados">
                    <p class="sys-label gs-grupos-titulo">Grupos selecionados ({gruposSelecionados.length})</p>
                    <ul class="gs-grupos-lista">
                        {#each gruposDetalhados as grupo (grupo.id)}
                            <li class="gs-grupo-card">
                                <div class="gs-grupo-topo">
                                    <strong>{grupo.info?.name ?? `Grupo #${grupo.id}`}</strong>
                                    {#if grupo.info?.code}<code class="gs-grupo-codigo">{grupo.info.code}</code>{/if}
                                </div>
                                {#if grupo.info?.description}
                                    <p class="gs-grupo-descricao">{grupo.info.description}</p>
                                {/if}
                                <p class="gs-grupo-resumo">
                                    {grupo.info?.userids.length ?? 0} membro(s) · {grupo.info?.cohortids.length ?? 0} coorte(s)
                                </p>
                                {#if grupo.info && grupo.info.userids.length > 0}
                                    <details class="gs-grupo-detalhes">
                                        <summary>Ver membros</summary>
                                        <ul class="gs-grupo-nomes">
                                            {#each grupo.info.userids as uid (uid)}
                                                <li>{nomeUsuario(uid)}</li>
                                            {/each}
                                        </ul>
                                    </details>
                                {/if}
                                {#if grupo.info && grupo.info.cohortids.length > 0}
                                    <details class="gs-grupo-detalhes">
                                        <summary>Ver coortes</summary>
                                        <ul class="gs-grupo-nomes">
                                            {#each grupo.info.cohortids as cid (cid)}
                                                <li>{nomeCoorte(cid)}</li>
                                            {/each}
                                        </ul>
                                    </details>
                                {/if}
                            </li>
                        {/each}
                    </ul>
                </section>
            {/if}

            <label class="sys-label" for="enq-inicio">Data de abertura</label>
            <input id="enq-inicio" class="sys-input" type="date" required bind:value={dataInicio} />

            <label class="sys-label" for="enq-fim">Data de encerramento</label>
            <input id="enq-fim" class="sys-input" type="date" required bind:value={dataFim} />

            <label class="sys-label"><input type="checkbox" bind:checked={anonima} /> Anônima</label>

            <div class="gs-rodape">
                {#if registro}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    {registro ? 'Salvar' : 'Encaminhar'}
                </button>
            </div>
        </form>
    {/if}

    {#if entidade === 'modelo'}
        <form class="gs-campos" onsubmit={pedirConfirmacaoModelo}>
            <label class="sys-label" for="enq-modelo-nome">Nome</label>
            <input id="enq-modelo-nome" class="sys-input" type="text" required bind:value={nomeModelo} />

            <label class="sys-label" for="enq-modelo-codigo">Código</label>
            <input id="enq-modelo-codigo" class="sys-input" type="text" required readonly bind:value={codigoModelo}
                placeholder="TMEQ0001" />

            <label class="sys-label" for="enq-modelo-descricao">Descrição</label>
            <textarea id="enq-modelo-descricao" class="sys-textarea" rows="3" bind:value={descricaoModelo}></textarea>

            <div class="gs-perguntas">
                {#each perguntas as p, i (i)}
                    <fieldset class="gs-pergunta">
                        <legend>Pergunta {i + 1}: {rotulosPergunta[p.tipo]}</legend>
                        <label class="sys-label" for={`enq-p-${i}`}>Enunciado</label>
                        <input id={`enq-p-${i}`} class="sys-input" type="text" required bind:value={p.enunciado} />
                        {#if p.tipo === 'alternativas5'}
                            {#each p.alternativas as _, j}
                                <label class="sys-label" for={`enq-p-${i}-${j}`}>Alternativa {j + 1}</label>
                                <input id={`enq-p-${i}-${j}`} class="sys-input" type="text" required bind:value={p.alternativas[j]} />
                            {/each}
                        {:else if p.tipo === 'escala10'}
                            <p class="sys-muted">Alternativas: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 (escolha única).</p>
                        {:else if p.tipo === 'likert5'}
                            <p class="sys-muted">Alternativas: Discordo totalmente · Discordo parcialmente · Nem concordo nem discordo · Concordo parcialmente · Concordo totalmente (escolha única).</p>
                        {/if}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm" onclick={() => removerPergunta(i)}>Remover pergunta</button>
                    </fieldset>
                {/each}

                <div class="gs-rodape">
                    <select class="sys-select" aria-label="Tipo da nova pergunta" bind:value={tipoNova}>
                        {#each Object.entries(rotulosPergunta) as [valor, rotulo] (valor)}
                            <option value={valor}>{rotulo}</option>
                        {/each}
                    </select>
                    <button type="button" class="sys-btn sys-btn-outline" onclick={adicionarPergunta}>Adicionar pergunta</button>
                </div>
            </div>

            <div class="gs-rodape">
                {#if registro}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || perguntas.length === 0} aria-busy={salvando}>Salvar</button>
            </div>
        </form>
    {/if}

    {#if entidade === 'tipo'}
        <form class="gs-campos" onsubmit={pedirConfirmacaoTipo}>
            <label class="sys-label" for="enq-tipo-nome">Nome</label>
            <input id="enq-tipo-nome" class="sys-input" type="text" required bind:value={nomeTipo} />

            <label class="sys-label" for="enq-tipo-codigo">Código</label>
            <input id="enq-tipo-codigo" class="sys-input" type="text" required readonly bind:value={codigoTipo}
                placeholder="TENQ0001" />

            <label class="sys-label" for="enq-tipo-descricao">Descrição</label>
            <textarea id="enq-tipo-descricao" class="sys-textarea" rows="3" bind:value={descricaoTipo}></textarea>

            <section class="gs-tarefas" aria-labelledby="gs-tarefas-titulo">
                <p class="sys-label" id="gs-tarefas-titulo">Tarefas do fluxo</p>
                {#if tarefas.length === 0}
                    <p class="sys-muted">Nenhuma tarefa. Adicione ao menos uma análise e a tarefa de arquivamento.</p>
                {:else}
                    <ol class="gs-tarefas-lista">
                        {#each tarefas as tarefa, i (i)}
                            <li class="gs-tarefa">
                                <span class="sys-badge sys-badge-ghost">{i + 1}</span>
                                <span class="gs-tarefa-tipo">{tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}</span>
                                <select class="sys-select" aria-label={`Responsável pela tarefa ${i + 1}`}
                                    required bind:value={tarefa.userid}>
                                    <option value={0} disabled>Responsável</option>
                                    {#each usuarios as u (u.id)}
                                        <option value={u.id}>{u.nome}</option>
                                    {/each}
                                </select>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm"
                                    onclick={() => removerTarefa(i)}>Remover</button>
                            </li>
                        {/each}
                    </ol>
                {/if}
                <div class="gs-rodape">
                    <select class="sys-select" aria-label="Tipo da nova tarefa" bind:value={tipoNovaTarefa}
                        disabled={temArquivamento}>
                        <option value="analise">Análise</option>
                        <option value="arquivamento" disabled={!temAnalise}>Arquivamento</option>
                    </select>
                    <button type="button" class="sys-btn sys-btn-outline" disabled={temArquivamento}
                        onclick={adicionarTarefa}>Adicionar tarefa</button>
                </div>
                <p class="sys-muted">
                    Podem existir uma ou mais análises, na ordem exibida, e exatamente um arquivamento.
                </p>
            </section>

            {#if registro && enquetesDoTipo > 0}
                <div class="sys-alert sys-alert-warning" role="status">
                    <p>
                        Este tipo já foi usado por {enquetesDoTipo}
                        {enquetesDoTipo === 1 ? 'enquete' : 'enquetes'}.
                        {#if filaAlterada}
                            <strong>A fila foi alterada:</strong> as enquetes já encaminhadas mantêm o fluxo
                            do momento do encaminhamento; a nova fila vale só para as próximas.
                        {:else}
                            Alterar as tarefas vale só para as próximas enquetes: as já encaminhadas
                            mantêm o fluxo atual.
                        {/if}
                    </p>
                </div>
            {/if}

            <div class="gs-rodape">
                {#if registro}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || !tarefasValidas} aria-busy={salvando}>Salvar</button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={assinaturaAberta}
    titulo="Encaminhar enquete"
    mensagem="Confirmar o encaminhamento desta enquete aos grupos escolhidos?"
    textoConfirmar="Encaminhar"
    aoConfirmar={confirmarEnquete}
    aoCancelar={() => (assinaturaAberta = false)}
/>

<DialogoConfirmacao
    aberto={confirmacaoModelo}
    titulo="Salvar modelo"
    mensagem={`Confirmar o cadastro do modelo "${nomeModelo}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoModelo = false;
        void salvarModelo();
    }}
    aoCancelar={() => (confirmacaoModelo = false)}
/>

<DialogoConfirmacao
    aberto={confirmacaoTipo}
    titulo="Salvar tipo de enquete"
    mensagem={`Confirmar o cadastro do tipo "${nomeTipo}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoTipo = false;
        void salvarTipo();
    }}
    aoCancelar={() => (confirmacaoTipo = false)}
/>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        justify-content: flex-end;
        gap: 0.5rem;
        flex-wrap: wrap;
    }
    /* Fila de tarefas do tipo e prévia do fluxo na enquete. */
    .gs-tarefas {
        display: grid;
        gap: 0.5rem;
    }
    .gs-tarefas-lista {
        display: grid;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-tarefa {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-tarefa-tipo {
        min-width: 7.5rem;
        font-weight: 600;
    }
    .gs-tarefa .sys-select {
        flex: 1 1 12rem;
        min-width: 10rem;
    }
    /* Detalhes dos grupos marcados: leitura rápida sem sair do passo Enquete. */
    .gs-grupos-detalhe {
        display: grid;
        gap: 0.5rem;
    }
    .gs-grupos-titulo {
        margin: 0;
    }
    .gs-grupos-lista {
        display: grid;
        gap: 0.5rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-grupo-card {
        display: grid;
        gap: 0.25rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.75rem;
    }
    .gs-grupo-topo {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-grupo-codigo {
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
    .gs-grupo-descricao,
    .gs-grupo-resumo {
        margin: 0;
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
    .gs-grupo-detalhes summary {
        cursor: pointer;
        font-size: 0.8125rem;
    }
    .gs-grupo-nomes {
        margin: 0.25rem 0 0;
        padding-left: 1.25rem;
        font-size: 0.8125rem;
    }
</style>
