<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DadosDetalhe, DetalheEnquete, SubturmaOpcao, Usuario } from './types';
    import DestinatariosEnquete from './DestinatariosEnquete.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaEnquetes from './ListaEnquetes.svelte';
    import ListaModelosEnquete from './ListaModelosEnquete.svelte';

    // A etapa fica no App (bindable) para a sidebar Cadastrados saber qual lista mostrar.
    // As etapas e a navegação Voltar/Próximo ficam no shell do drawer.
    /** Etapas do drawer: o modelo escolhe o tipo de fluxo e a enquete herda dele. */
    type Entidade = 'modelo' | 'enquete';
    /** Tarefa da fila do tipo de fluxo: análise (em ordem) ou arquivamento (a última). */
    type TipoTarefa = 'analise' | 'arquivamento';
    type Tarefa = { tipo: TipoTarefa; userid: number };
    let {
        config,
        aoSalvo,
        entidade = $bindable('modelo'),
        registro = null,
        aoCancelar,
        aoErro,
        aoDetalhar,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        entidade?: Entidade;
        /** Registro em edição carregado pela lista (Editar); nulo cria um novo. */
        registro?: DetalheEnquete | null;
        aoCancelar?: () => void;
        /** Erro, detalhe e edição vindos da lista embutida de cadastrados. */
        aoErro: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
        aoEditar: (entidade: Entidade, id: number) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um cadastro.
    let versaoListas = $state(0);

    // Modelo: nome, código TMEQ e perguntas. Perguntas têm tipo e enunciado; alternativas só nos tipos que pedem.
    type TipoPergunta = 'curta' | 'longa' | 'alternativas5' | 'numerica' | 'escala10' | 'likert5' | 'rotulo';
    const rotulosPergunta: Record<TipoPergunta, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Entrada numérica',
        escala10: 'Pontuação de 1 a 10',
        likert5: 'Likert 5',
        rotulo: 'Rótulo',
    };
    /** Pergunta em edição no modelo: a página é a posição dela no questionário. */
    type PerguntaModeloForm = { tipo: TipoPergunta; enunciado: string; alternativas: string[]; pagina: number };
    let nomeModelo = $state('');
    let codigoModelo = $state('');
    let descricaoModelo = $state('');
    let perguntas = $state<PerguntaModeloForm[]>([]);
    // Páginas do modelo: primeiro se cria a página, depois as perguntas entram nela.
    // Sem página criada o botão de adicionar pergunta fica indisponível.
    let totalPaginas = $state(0);
    /** Página aberta no modal de perguntas; 0 quando o modelo ainda não tem página. */
    let paginaAtual = $state(0);
    let perguntasAbertas = $state(false);
    let dialogoPerguntas: HTMLDialogElement | undefined = $state();
    /** Página aguardando a confirmação da exclusão (a remoção apaga as perguntas dela). */
    let paginaRemover = $state(0);
    let tipoNova = $state<TipoPergunta>('curta');
    // Tipo de fluxo do modelo: define a fila de tarefas da enquete encaminhada.
    // A lista só traz os tipos marcados para **Enquete** (`enquete_listar`).
    let tipoFluxoModeloId = $state(0);

    // Enquete: modelo (dropdown, 1 seleção), título, subturmas (multiseleção) e datas.
    let tiposLista = $state<{ id: number; name: string; code: string; tarefas: Tarefa[] }[]>([]);
    let modelosLista = $state<{ id: number; name: string; tipoid: number }[]>([]);
    // Subturmas com os usuários do snapshot: a tela mostra e ajusta os destinatários.
    let subturmasLista = $state<SubturmaOpcao[]>([]);
    let modeloId = $state(0);
    let tituloEnquete = $state('');
    let subturmaids = $state<number[]>([]);
    /** Usuários da subturma retirados e usuários acrescentados na tela. */
    let removidos = $state<number[]>([]);
    let adicionados = $state<number[]>([]);
    let dataInicio = $state('');
    let dataFim = $state('');
    let anonima = $state(false);
    let assinaturaAberta = $state(false);

    // A lista de usuários vem do Moodle para mostrar o responsável de cada tarefa
    // do tipo de fluxo na prévia e os destinatários escolhidos.
    let usuarios = $state<Usuario[]>([]);

    let erro = $state('');
    let salvando = $state(false);
    // Confirmação do Salvar do modelo (§8); a enquete já confirma em assinaturaAberta.
    let confirmacaoModelo = $state(false);

    onMount(async () => {
        const u = await operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios');
        if (u.ok) {
            // Sem esta lista os selects de responsável pelas tarefas ficariam vazios.
            usuarios = u.usuarios.map((x) => ({ ...x, id: Number(x.id) }));
        }
        await atualizarCodigoModelo();
        await carregarDropdownsEnquete();
    });

    /**
     * Tipos, modelos e subturmas para os dropdowns da enquete.
     *
     * Roda no onMount e de novo ao entrar na etapa Enquete, porque o tipo, o
     * modelo ou a subturma podem ter acabado de ser criados no drawer.
     */
    async function carregarDropdownsEnquete(reaplicar = true): Promise<void> {
        const [en, sub] = await Promise.all([
            operationApi<{
                tipos: { id: number; name: string; code: string; tarefas?: { tipo: string; userid: number }[] }[];
                modelos: { id: number; name: string; tipoid: number }[];
            }>(
                config.apiUrl, config.sesskey, 'enquete_listar',
            ),
            operationApi<{
                registros: { id: number; name: string; userids: string }[];
            }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'subturma' }),
        ]);
        if (en.ok) {
            // A fila do tipo de fluxo vem junto: o modelo e a nova enquete mostram
            // a prévia do fluxo do tipo escolhido.
            tiposLista = en.tipos.map((t) => ({
                id: Number(t.id),
                name: t.name,
                code: t.code,
                tarefas: (t.tarefas ?? []).map((tarefa) => ({
                    tipo: tarefa.tipo === 'arquivamento' ? 'arquivamento' : 'analise',
                    userid: Number(tarefa.userid),
                })),
            }));
            modelosLista = en.modelos.map((m) => ({
                id: Number(m.id),
                name: m.name,
                tipoid: Number(m.tipoid ?? 0),
            }));
        }
        if (sub.ok) {
            // O snapshot de cada subturma já traz quem ela leva para a enquete.
            subturmasLista = sub.registros.map((subturma) => ({
                id: Number(subturma.id),
                nome: subturma.name,
                userids: idsDoJson(subturma.userids),
            }));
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

    /** Converte um campo JSON de ids (subturma/userids) em lista de números. */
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

    /** Usuários (união) das subturmas escolhidas, na ordem dos snapshots. */
    function usuariosDeSubturmas(ids: number[]): number[] {
        const uniao: number[] = [];
        for (const subturma of subturmasLista) {
            if (!ids.includes(subturma.id)) continue;
            for (const uid of subturma.userids) {
                if (!uniao.includes(uid)) uniao.push(uid);
            }
        }
        return uniao;
    }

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
        if (r.entidade === 'modelo') {
            nomeModelo = r.name ?? '';
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigoModelo++;
            codigoModelo = r.code ?? '';
            descricaoModelo = r.description ?? '';
            tipoFluxoModeloId = Number(r.tipoid ?? 0);
            perguntas = (r.perguntas ?? []).map((p) => ({
                tipo: p.tipo as TipoPergunta,
                enunciado: p.enunciado,
                alternativas: [...(p.alternativas ?? [])],
                pagina: Number(p.pagina ?? 1),
            }));
            // As páginas vêm das perguntas gravadas: a última página usada é a última do modelo.
            totalPaginas = perguntas.reduce((maior, p) => Math.max(maior, p.pagina), 0);
            paginaAtual = totalPaginas > 0 ? 1 : 0;
            return;
        }
        tituloEnquete = r.name ?? '';
        modeloId = Number(r.modeloid ?? 0);
        subturmaids = (r.subturmaids ?? []).map(Number);
        // O gravado é a lista final: a diferença para os usuários da subturma
        // reconstrói o que foi removido e o que foi acrescentado.
        const finais = (r.userids ?? []).map(Number);
        const daSubturma = usuariosDeSubturmas(subturmaids);
        removidos = daSubturma.filter((uid) => !finais.includes(uid));
        adicionados = finais.filter((uid) => !daSubturma.includes(uid));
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
        if (entidade === 'modelo') {
            nomeModelo = '';
            descricaoModelo = '';
            tipoFluxoModeloId = 0;
            perguntas = [];
            totalPaginas = 0;
            paginaAtual = 0;
            perguntasAbertas = false;
            void atualizarCodigoModelo();
        } else {
            tituloEnquete = '';
            modeloId = 0;
            subturmaids = [];
            removidos = [];
            adicionados = [];
            dataInicio = '';
            dataFim = '';
            anonima = false;
        }
        aoCancelar?.();
    }

    /** Tipo de fluxo do modelo em edição ou sendo criado. */
    const tipoFluxoDoModelo = $derived(tiposLista.find((tipo) => tipo.id === tipoFluxoModeloId) ?? null);

    /** Modelo escolhido na etapa Enquete; o tipo de fluxo dele define a fila. */
    const modeloSelecionado = $derived(modelosLista.find((m) => m.id === modeloId) ?? null);

    /** Fila do tipo de fluxo do modelo escolhido, para a prévia do fluxo. */
    const fluxoSelecionado = $derived(
        tiposLista.find((tipo) => tipo.id === (modeloSelecionado?.tipoid ?? 0))?.tarefas ?? [],
    );

    // Respostas atrasadas do próximo código não podem sobrescrever o código
    // do modelo que está sendo editado.
    let geracaoCodigoModelo = 0;

    /** Perguntas da página aberta no modal: cada página mostra só as suas. */
    const perguntasDaPagina = $derived(perguntas.filter((p) => p.pagina === paginaAtual));

    // O <dialog> nativo é a camada modal do perguntas: showModal/close seguem o estado.
    $effect(() => {
        if (!dialogoPerguntas) return;
        if (perguntasAbertas && !dialogoPerguntas.open) {
            dialogoPerguntas.showModal();
        } else if (!perguntasAbertas && dialogoPerguntas.open) {
            dialogoPerguntas.close();
        }
    });

    /** Abre o modal de perguntas; sem página criada ele só oferece criar a primeira. */
    function abrirPerguntas(): void {
        if (totalPaginas > 0) {
            paginaAtual = Math.min(Math.max(1, paginaAtual), totalPaginas);
        }
        perguntasAbertas = true;
    }

    function fecharPerguntas(): void {
        perguntasAbertas = false;
        // O Esc do <dialog> nativo não passa por aqui: fecha pelo estado e mantém o botão coerente.
        if (dialogoPerguntas?.open) {
            dialogoPerguntas.close();
        }
    }

    /** Cria a página seguinte: é pré-requisito para inserir perguntas. */
    function novaPagina(): void {
        totalPaginas += 1;
        paginaAtual = totalPaginas;
        erro = '';
    }

    function irParaPagina(pagina: number): void {
        if (totalPaginas === 0) return;
        paginaAtual = Math.min(Math.max(1, pagina), totalPaginas);
    }

    /** Remove a página aberta; com perguntas nela, confirma antes (perde os itens). */
    function pedirRemoverPagina(): void {
        if (totalPaginas === 0) return;
        if (perguntas.some((p) => p.pagina === paginaAtual)) {
            paginaRemover = paginaAtual;
            return;
        }
        removerPagina(paginaAtual);
    }

    function removerPagina(pagina: number): void {
        // As páginas são a ordem do questionário: as seguintes sobem uma posição.
        perguntas = perguntas
            .filter((p) => p.pagina !== pagina)
            .map((p) => (p.pagina > pagina ? { ...p, pagina: p.pagina - 1 } : p));
        totalPaginas = Math.max(0, totalPaginas - 1);
        paginaAtual = totalPaginas === 0 ? 0 : Math.min(pagina, totalPaginas);
        paginaRemover = 0;
    }

    /** Adiciona uma pergunta na página aberta. Sem página criada não há onde inserir. */
    function adicionarPergunta(): void {
        if (totalPaginas === 0) {
            erro = 'Crie uma página antes de adicionar perguntas.';
            return;
        }
        erro = '';
        const alternativas = tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [];
        perguntas = [...perguntas, { tipo: tipoNova, enunciado: '', alternativas, pagina: paginaAtual }];
    }

    function removerPergunta(alvo: PerguntaModeloForm): void {
        perguntas = perguntas.filter((p) => p !== alvo);
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    /** Numeração da pergunta no modelo inteiro, como o respondente a vê. */
    function numeroPergunta(alvo: PerguntaModeloForm): number {
        return perguntas.indexOf(alvo) + 1;
    }

    /** Abre a confirmação do modelo antes de gravar. */
    function pedirConfirmacaoModelo(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        confirmacaoModelo = true;
    }

    async function salvarModelo(): Promise<void> {
        erro = '';
        if (!tipoFluxoModeloId) {
            erro = 'Escolha o tipo de fluxo do modelo: é ele que define as tarefas da enquete.';
            return;
        }
        if (totalPaginas === 0) {
            erro = 'Crie ao menos uma página e insira as perguntas nela.';
            return;
        }
        if (perguntas.length === 0) {
            erro = 'Adicione ao menos uma pergunta ao modelo.';
            return;
        }
        // As perguntas ficam no modal, fora do <form>: a validação nativa não
        // alcança esses campos, então a checagem é feita aqui antes de enviar.
        if (perguntas.some((p) => !p.enunciado.trim())) {
            erro = 'Preencha o enunciado de todas as perguntas.';
            return;
        }
        if (perguntas.some((p) => p.tipo === 'alternativas5' && p.alternativas.some((a) => !a.trim()))) {
            erro = 'Preencha as 5 alternativas de cada pergunta de 5 alternativas.';
            return;
        }
        salvando = true;
        const editando = registro?.entidade === 'modelo';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'modelo',
            ...(editando ? { id: registro!.id } : {}),
            name: nomeModelo,
            code: codigoModelo,
            description: descricaoModelo,
            tipoid: tipoFluxoModeloId,
            perguntas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        aoSalvo(editando ? 'Modelo de enquete atualizado.' : 'Modelo de enquete salvo.');
        nomeModelo = '';
        descricaoModelo = '';
        tipoFluxoModeloId = 0;
        perguntas = [];
        totalPaginas = 0;
        paginaAtual = 0;
        perguntasAbertas = false;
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
            modeloid: modeloId,
            subturmaids,
            removidos,
            adicionados,
            datainicio: dataInicio,
            datafim: dataFim,
            anonima,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoListas++;
        aoSalvo(editando ? 'Enquete atualizada.' : 'Enquete encaminhada.');
        tituloEnquete = '';
        subturmaids = [];
        removidos = [];
        adicionados = [];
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

</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {#if entidade === 'enquete'}
            {registro ? 'Editar: Enquete' : 'Novo: Enquete'}
        {:else}
            {registro ? 'Editar: Modelo de enquete' : 'Novo: Modelo de enquete'}
        {/if}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if entidade === 'enquete'}
        <form class="gs-campos" onsubmit={pedirAssinatura}>
            <label class="sys-label" for="enq-modelo-sel">Modelo</label>
            <select id="enq-modelo-sel" class="sys-select" required bind:value={modeloId} disabled={!!registro}>
                <option value={0} disabled>Escolha um modelo</option>
                {#each modelosLista as m (m.id)}
                    <option value={m.id}>{m.name}</option>
                {/each}
            </select>
            <p class="sys-muted">
                O <strong>tipo de fluxo</strong> da enquete vem do modelo escolhido — é ele que
                define quem analisa e quem arquiva.
            </p>

            {#if fluxoSelecionado.length}
                <section class="gs-fluxo" aria-label="Fluxo definido pelo tipo de fluxo do modelo">
                    <p class="sys-label">Fluxo do tipo de fluxo do modelo</p>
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

            {#if registro}
                <p class="sys-muted">Modelo, título e destinatários não mudam depois do encaminhamento; ajuste apenas as datas e a identificação.</p>
            {/if}

            <label class="sys-label" for="enq-titulo">Título</label>
            <input id="enq-titulo" class="sys-input" type="text" required bind:value={tituloEnquete} disabled={!!registro} />

            <DestinatariosEnquete subturmas={subturmasLista} {usuarios}
                bind:subturmaids bind:removidos bind:adicionados desabilitado={!!registro} />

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

        <!-- Enquetes cadastradas: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, detalhe, edição e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Enquetes cadastradas">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Enquetes cadastradas</h4>
            <ListaEnquetes {config} versao={versaoListas}
                aoEditar={(id) => aoEditar('enquete', id)} {aoErro} aoSucesso={excluiu} {aoDetalhar} />
        </section>
    {/if}

    {#if entidade === 'modelo'}
        <form class="gs-campos" onsubmit={pedirConfirmacaoModelo}>
            <label class="sys-label" for="enq-modelo-nome">Nome</label>
            <input id="enq-modelo-nome" class="sys-input" type="text" required bind:value={nomeModelo} />

            <label class="sys-label" for="enq-modelo-codigo">Código</label>
            <input id="enq-modelo-codigo" class="sys-input" type="text" required readonly bind:value={codigoModelo}
                placeholder="TMEQ0001" />

            <label class="sys-label" for="enq-modelo-tipo">Tipo de fluxo</label>
            <select id="enq-modelo-tipo" class="sys-select" required bind:value={tipoFluxoModeloId}>
                <option value={0} disabled>Escolha o tipo de fluxo</option>
                {#each tiposLista as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name}</option>
                {/each}
            </select>
            {#if tiposLista.length === 0}
                <p class="sys-vazio">
                    Nenhum tipo de fluxo marcado para Enquete. Cadastre um em
                    <strong>Novo tipo de fluxo, check-list e legenda</strong>.
                </p>
            {/if}
            <p class="sys-muted">
                O tipo de fluxo define as tarefas da enquete e é cadastrado em
                <strong>Novo tipo de fluxo, check-list e legenda</strong>. Só aparecem aqui os tipos marcados para
                <strong>Enquete</strong>.
            </p>
            {#if tipoFluxoDoModelo}
                <section class="gs-fluxo" aria-label="Fluxo definido pelo tipo de fluxo escolhido">
                    <p class="sys-label">Fluxo do tipo de fluxo</p>
                    <ol class="gs-tarefas-lista">
                        {#each tipoFluxoDoModelo.tarefas as tarefa, i (i)}
                            <li class="gs-tarefa">
                                <span class="sys-badge sys-badge-ghost">{i + 1}</span>
                                <span class="gs-tarefa-tipo">{tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}</span>
                                <span class="sys-muted">{nomeUsuario(tarefa.userid)}</span>
                            </li>
                        {/each}
                    </ol>
                </section>
            {/if}

            <label class="sys-label" for="enq-modelo-descricao">Descrição</label>
            <textarea id="enq-modelo-descricao" class="sys-textarea" rows="3" bind:value={descricaoModelo}></textarea>

            <section class="gs-perguntas-resumo" aria-label="Perguntas do modelo">
                <p class="sys-label">Perguntas</p>
                {#if totalPaginas === 0}
                    <p class="sys-muted">Nenhuma página criada. Crie a primeira página para inserir perguntas.</p>
                {:else}
                    <p class="sys-muted">
                        {totalPaginas} {totalPaginas === 1 ? 'página' : 'páginas'} ·
                        {perguntas.length} {perguntas.length === 1 ? 'pergunta' : 'perguntas'}
                    </p>
                {/if}
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={abrirPerguntas}>
                    {totalPaginas === 0 ? 'Criar páginas e perguntas' : 'Gerenciar perguntas'}
                </button>
            </section>

            <div class="gs-rodape">
                {#if registro}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || perguntas.length === 0} aria-busy={salvando}>Salvar</button>
            </div>
        </form>

        <!-- Modelos cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, detalhe, edição e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Modelos de enquete cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Modelos de enquete cadastrados</h4>
            <ListaModelosEnquete {config} versao={versaoListas}
                aoEditar={(id) => aoEditar('modelo', id)} {aoErro} aoSucesso={excluiu} {aoDetalhar} />
        </section>
    {/if}

</div>

<!-- Perguntas do modelo em modal central: a página é criada primeiro e as
     perguntas entram nela; Voltar/Próximo percorrem as páginas do questionário. -->
<dialog class="sys-modal gs-modal-perguntas" aria-labelledby="gs-perguntas-titulo"
    bind:this={dialogoPerguntas}
    oncancel={(evento) => {
        evento.preventDefault();
        fecharPerguntas();
    }}>
    <div class="sys-card-body">
        <div class="gs-modal-cabecalho">
            <div>
                <h2 id="gs-perguntas-titulo" class="sys-card-title">Perguntas do modelo</h2>
                <p class="sys-muted gs-modal-subtitulo">
                    Crie as páginas primeiro e insira as perguntas em cada uma.
                </p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharPerguntas}>Fechar</button>
        </div>

        {#if erro}
            <!-- O erro também aparece aqui: o formulário fica atrás do modal. -->
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {/if}

        {#if totalPaginas === 0}
            <p class="sys-vazio">Nenhuma página criada. Crie a primeira página para inserir perguntas.</p>
            <div class="gs-rodape">
                <button type="button" class="sys-btn sys-btn-primary" onclick={novaPagina}>Nova página</button>
            </div>
        {:else}
            <div class="gs-paginas-nav">
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" disabled={paginaAtual <= 1}
                    onclick={() => irParaPagina(paginaAtual - 1)}>Voltar</button>
                <span class="sys-muted" role="status">Página {paginaAtual} de {totalPaginas}</span>
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" disabled={paginaAtual >= totalPaginas}
                    onclick={() => irParaPagina(paginaAtual + 1)}>Próximo</button>
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={novaPagina}>Nova página</button>
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm sys-btn-error"
                    onclick={pedirRemoverPagina}>Remover página</button>
            </div>

            <div class="gs-perguntas">
                {#if perguntasDaPagina.length === 0}
                    <p class="sys-vazio">Nenhuma pergunta nesta página.</p>
                {/if}
                {#each perguntasDaPagina as p, i (p)}
                    <fieldset class="gs-pergunta">
                        <legend>Pergunta {numeroPergunta(p)} · {rotulosPergunta[p.tipo]}</legend>
                        <label class="sys-label" for={`enq-p-${paginaAtual}-${i}`}>Enunciado</label>
                        {#if p.tipo === 'rotulo'}
                            <textarea id={`enq-p-${paginaAtual}-${i}`} class="sys-textarea" rows="3" required
                                bind:value={p.enunciado}></textarea>
                            <p class="sys-muted">Rótulo: o texto aparece na enquete sem pedir resposta.</p>
                        {:else}
                            <input id={`enq-p-${paginaAtual}-${i}`} class="sys-input" type="text" required
                                bind:value={p.enunciado} />
                        {/if}
                        {#if p.tipo === 'alternativas5'}
                            {#each p.alternativas as _, j}
                                <label class="sys-label" for={`enq-p-${paginaAtual}-${i}-${j}`}>Alternativa {j + 1}</label>
                                <input id={`enq-p-${paginaAtual}-${i}-${j}`} class="sys-input" type="text" required
                                    bind:value={p.alternativas[j]} />
                            {/each}
                        {:else if p.tipo === 'escala10'}
                            <p class="sys-muted">Alternativas: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 (escolha única).</p>
                        {:else if p.tipo === 'likert5'}
                            <p class="sys-muted">
                                Alternativas (escolha única, com os pesos do relatório): Discordo totalmente (peso 5) ·
                                Discordo parcialmente (peso 4) · Nem concordo nem discordo (peso 3) ·
                                Concordo parcialmente (peso 2) · Concordo totalmente (peso 1).
                            </p>
                        {/if}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm"
                            onclick={() => removerPergunta(p)}>Remover pergunta</button>
                    </fieldset>
                {/each}
            </div>

            <div class="gs-rodape">
                <select class="sys-select" aria-label="Tipo da nova pergunta" bind:value={tipoNova}>
                    {#each Object.entries(rotulosPergunta) as [valor, rotulo] (valor)}
                        <option value={valor}>{rotulo}</option>
                    {/each}
                </select>
                <button type="button" class="sys-btn sys-btn-outline" onclick={adicionarPergunta}>Adicionar pergunta</button>
            </div>
        {/if}
    </div>
</dialog>

<DialogoConfirmacao
    aberto={paginaRemover > 0}
    titulo="Remover página"
    mensagem={`Remover a página ${paginaRemover} do modelo? As perguntas dessa página também serão removidas.`}
    textoConfirmar="Remover"
    aoConfirmar={() => removerPagina(paginaRemover)}
    aoCancelar={() => (paginaRemover = 0)}
/>

<DialogoConfirmacao
    aberto={assinaturaAberta}
    titulo="Encaminhar enquete"
    mensagem="Confirmar o encaminhamento desta enquete aos destinatários escolhidos?"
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

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    /* Resumo das perguntas no formulário: o trabalho acontece no modal. */
    .gs-perguntas-resumo {
        display: grid;
        gap: 0.35rem;
        justify-items: start;
    }
    /* Modal de perguntas: mais largo que o de confirmação, porque cada página
       traz os campos de todas as perguntas dela. */
    .gs-modal-perguntas {
        width: min(720px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    .gs-modal-cabecalho {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.75rem;
    }
    .gs-modal-subtitulo {
        margin: 0.15rem 0 0;
    }
    /* Voltar/Próximo das páginas do questionário, com as ações de página. */
    .gs-paginas-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0.75rem 0;
    }
    /* Perguntas do modelo: uma pilha de blocos e cada pergunta no padrão do
       formulário de resposta (fieldset com borda e legenda). */
    .gs-perguntas {
        display: grid;
        gap: 0.6rem;
    }
    .gs-pergunta {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
        display: grid;
        gap: 0.5rem;
    }
    .gs-pergunta legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-rodape {
        display: flex;
        justify-content: flex-end;
        gap: 0.5rem;
        flex-wrap: wrap;
    }
    /* Fila de tarefas do tipo e prévia do fluxo na enquete. */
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
</style>
