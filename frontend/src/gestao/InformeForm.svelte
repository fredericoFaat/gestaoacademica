<script lang="ts">
    /**
     * Etapa Informe do fluxo de informes (§11).
     *
     * A **modalidade de fluxo não é escolhida aqui**: ela vem da modalidade de informe
     * selecionado (`informemodalidadetextoid`), que carrega o tipo e as áreas de texto.
     * A tela só mostra o fluxo do tipo da modalidade, para conferência — o servidor
     * deriva o tipo da modalidade na gravação.
     *
     * Os informes já encaminhados ficam no fim deste formulário, com edição e
     * exclusão (§13); a etapa Modalidade de informe mantém a seção Cadastrados.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { CampoInforme, InformeResumo, ModalidadeInforme, TarefaEnquete } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import ListaInformes from './ListaInformes.svelte';
    import { ChevronDownOutline } from 'flowbite-svelte-icons';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    type TipoInforme = { id: number; name: string; title: string; tarefas: TarefaEnquete[] };

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Informe em edição carregado pela lista; nulo encaminha um novo. */
        registro?: InformeResumo | null;
        aoCancelar?: () => void;
        /** Erro e edição vindos da lista embutida de informes cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (informe: InformeResumo) => void;
    } = $props();

    // Recarrega a lista embutida depois de encaminhar ou excluir um informe.
    let versaoInformes = $state(0);

    let tipos = $state<TipoInforme[]>([]);
    let modalidades = $state<ModalidadeInforme[]>([]);
    let codigo = $state('');
    // Modalidade de check-list opcional: 0 encaminha o informe sem check-list.
    let informemodalidadeid = $state(0);
    // Modalidade de informe (áreas de texto): define o formulário do registro.
    let informemodalidadetextoid = $state(0);
    // Uma área por linha da modalidade, com o valor digitado (snapshot na gravação).
    let campos = $state<CampoInforme[]>([]);
    // Anexo: o SeletorAnexo (§6) guarda o arquivo e devolve o rascunho para a gravação.
    let seletorAnexo: ReturnType<typeof SeletorAnexo> | undefined = $state();
    let draftitemid = $state(0);
    let enviandoAnexo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let modalidadeSelecionado = $derived(modalidades.find((modalidade) => modalidade.id === informemodalidadetextoid) ?? null);
    // O tipo do informe é o da modalidade de informe escolhida: a modalidade define o
    // fluxo (a etapa Informe não pede o tipo). Sem modalidade — registro antigo — vale o
    // tipo já copiado no encaminhamento.
    let tipoid = $derived(modalidadeSelecionado?.tipoid ?? registro?.tipoid ?? 0);
    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    // A fila herdada vem junto da modalidade de informe (tarefas + responsáveis); a
    // lista de tipos é o reserva quando a modalidade antigo não a trouxer.
    let fluxoHerdado = $derived(modalidadeSelecionado?.tarefas ?? tipoSelecionado?.tarefas ?? []);
    let nomeFluxo = $derived(modalidadeSelecionado?.tiponome || tipoSelecionado?.name || '');

    /** Carrega os tipos, as modalidades de informe e, na criação, o próximo código Informe_. */
    onMount(async () => {
        const [t, m, c] = await Promise.all([
            // Todas as modalidades de fluxo: o fluxo mostrado é o do tipo da modalidade
            // escolhido, mesmo quando o tipo é antigo e não está marcado para a
            // modalidade informe. A lista aqui é só de consulta — a gravação
            // continua derivando o tipo da modalidade no servidor.
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey, 'fluxo_tipo_listar'),
            operationApi<{ modalidades: ModalidadeInforme[] }>(config.apiUrl, config.sesskey, 'informe_modalidade_texto_listar'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' }),
        ]);
        carregando = false;
        if (!t.ok) {
            erro = t.error;
        } else {
            tipos = t.tipos;
        }
        if (!m.ok) {
            erro = erro || m.error;
        } else {
            modalidades = m.modalidades;
        }
        if (registro) {
            // Edição: o código, o tipo e a modalidade vêm do registro; o backend os preserva.
            codigo = registro.title;
            informemodalidadeid = registro.informemodalidadeid ?? 0;
            informemodalidadetextoid = registro.informemodalidadetextoid ?? 0;
            campos = (registro.campos ?? []).map((campo) => ({ ...campo }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /**
     * Troca de modalidade: as áreas viram os campos do formulário. Os valores já
     * digitados são preservados quando a área tem o mesmo nome.
     */
    function trocarModalidade(id: number): void {
        informemodalidadetextoid = id;
        const modalidade = modalidades.find((item) => item.id === id);
        const anteriores = new Map(campos.map((campo) => [campo.nome, campo.valor]));
        campos = (modalidade?.areas ?? []).map((area) => ({
            ordem: area.ordem,
            nome: area.nome,
            // O tipo vem da modalidade e define o desenho do campo (input ou textarea).
            tipo: area.tipo ?? 'texto',
            valor: anteriores.get(area.nome) ?? '',
        }));
    }

    /** Valida os campos obrigatórios e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título do informe.';
            return;
        }
        if (!informemodalidadetextoid) {
            erro = 'Selecione a modalidade de informe.';
            return;
        }
        if (!tipoid) {
            erro = 'A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa Modalidade de informe e escolha uma modalidade de fluxo.';
            return;
        }
        confirmar = true;
    }

    /**
     * Grava o informe. Na criação ele segue para a primeira análise do tipo; na
     * edição só as áreas de texto e o anexo mudam (o fluxo já foi copiado do tipo).
     */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            informemodalidadeid,
            informemodalidadetextoid,
            campos: campos.map((campo) => ({ nome: campo.nome, valor: campo.valor })),
            draftitemid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (registro) {
            // A lista recarrega pelo App (§12); o formulário volta ao modo de criação.
            versaoInformes++;
            aoSalvo('Informe atualizado.');
            return;
        }
        versaoInformes++;
        aoSalvo('Informe encaminhado para a primeira análise do tipo.');
        await reiniciar();
    }

    /** Exclusão na lista embutida: recarrega os informes e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoInformes++;
        aoSalvo(mensagem);
    }

    /** Limpar: zera o preenchimento e volta a escolher a modalidade. */
    function limpar(): void {
        erro = '';
        informemodalidadetextoid = 0;
        informemodalidadeid = 0;
        campos = [];
        seletorAnexo?.limpar();
    }

    /** Deixa o formulário pronto para o próximo informe. */
    async function reiniciar(): Promise<void> {
        informemodalidadetextoid = 0;
        campos = [];
        seletorAnexo?.limpar();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }
</script>

<div class="gs-acesso">
    <!-- Todo o formulário (cabeçalho, aviso, campos e ações) fica no mesmo card
         com accordion; só a lista de informes cadastrados fica fora dele. -->
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><IconeInforme /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-if-titulo">{registro ? 'Editar informe' : 'Novo informe'}</h3>
            {#if registro}
                <p class="sys-muted">Ajuste a modalidade, os campos e o anexo do informe.</p>
            {/if}
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if !registro && modalidades.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de informe cadastrada. Cadastre uma modalidade na etapa
            <strong>Modalidade de informe</strong> — ela traz o <strong>modalidade de fluxo</strong>
            (quem analisa e arquiva) e os campos do formulário.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-if-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de informe
                </legend>
                {#if registro}
                    <p class="sys-muted">
                        O fluxo já foi copiado no encaminhamento: mudar a modalidade agora não altera as etapas em curso.
                    </p>
                {/if}
                <label class="sys-label" for="gs-if-modalidade">Modalidade de informe</label>
                <select id="gs-if-modalidade" class="sys-selecao" required
                    value={informemodalidadetextoid}
                    onchange={(evento) => trocarModalidade(Number((evento.currentTarget as HTMLSelectElement).value))}>
                    <option value={0}>Selecione a modalidade…</option>
                    <!-- Só o Título (§6): a modalidade de fluxo e os campos aparecem
                         logo abaixo, na prévia do fluxo e no formulário. -->
                    {#each modalidades as modalidade (modalidade.id)}
                        <option value={modalidade.id}>{modalidade.title}</option>
                    {/each}
                </select>
                {#if modalidadeSelecionado && !modalidadeSelecionado.tipoid}
                    <Alerta tom="erro" papel="alert">
                        A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa
                        <strong>Modalidade de informe</strong> e escolha uma modalidade de fluxo antes de encaminhar.
                    </Alerta>
                {/if}
                <!-- Fluxo herdado da modalidade, no desenho único da Enquete:
                     as tarefas na ordem e o responsável de cada uma. -->
                {#if fluxoHerdado.length > 0}
                    <FluxoTipo tarefas={fluxoHerdado}
                        rotulo={`Fluxo da modalidade de fluxo${nomeFluxo ? ` “${nomeFluxo}”` : ' herdado'}`} />
                {/if}
            </fieldset>

            <!-- Check-list, informações e arquivos dependem da modalidade: os cards
                 só aparecem depois de escolhida a modalidade de informe. -->
            {#if informemodalidadetextoid > 0}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Check-list (opcional)
                </legend>
                <!-- Modalidade de check-list: componente único, compartilhado com a
                     aviso (§11). -->
                <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="if" ajuda={false}
                    aoErro={(mensagem) => (erro = mensagem)} />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Informações do informe
                </legend>
                {#if campos.length > 0}
                    <!-- O Título da modalidade já está no seletor acima: aqui só os
                         campos, para o mesmo Título não aparecer duas vezes. -->
                    <p class="gs-acesso-fluxo-titulo">Campos do informe</p>
                    {#each campos as campo, indice (campo.nome)}
                        <label class="sys-label" for={`gs-if-area-${indice}`}>{campo.nome}</label>
                        {#if campo.tipo === 'input'}
                            <input id={`gs-if-area-${indice}`} class="sys-campo" type="text" required maxlength="255"
                                bind:value={campos[indice].valor} />
                        {:else}
                            <textarea id={`gs-if-area-${indice}`} class="sys-area-texto" rows="4" required
                                bind:value={campos[indice].valor}></textarea>
                        {/if}
                    {/each}
                {:else if modalidadeSelecionado}
                    <p class="sys-muted">A modalidade escolhida não tem campos do informe.</p>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">4</span> Arquivos (opcional)
                </legend>
                {#if registro?.arquivo}
                    <p class="sys-muted">
                        Anexo atual:
                        <a href={registro.arquivo.url}>{registro.arquivo.nome}</a>
                    </p>
                {/if}
                <SeletorAnexo {config} bind:this={seletorAnexo} bind:draftitemid bind:enviando={enviandoAnexo}
                    rotulo="Anexo (opcional, até 10 MB)"
                    dica={registro?.arquivo
                        ? 'PDF, DOC, DOCX, ODT, JPG ou PNG. Escolher um arquivo substitui o anexo atual.'
                        : 'PDF, DOC, DOCX, ODT, JPG ou PNG. O informe pode ser encaminhado sem anexo.'}
                    aoErro={(mensagem) => (erro = mensagem)} aoEscolher={() => (erro = '')} />
            </fieldset>

            <!-- As ações também dependem da modalidade: sem ela não há o que
                 limpar nem encaminhar. -->
            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando || enviandoAnexo} aria-busy={salvando}>
                    {registro ? 'Salvar alterações' : 'Encaminhar informe'}
                </button>
            </div>
            {/if}
        </form>
    {/if}
    </div>
    </details>

    <!-- A lista da etapa fica no fim do próprio formulário, como no Novo grupo
         (§13), em card com accordion; a seção Cadastrados da etapa Informe deixa
         de existir. -->
    <!-- Os informes cadastrados são do gestor e do técnico acadêmico com o
         Informe liberado nas Autorizações; os demais veem só o formulário. -->
    {#if config.podeGerirInforme === true}
    <details class="sys-cartao gs-novo-card">
        <summary class="gs-novo-resumo gs-lista-resumo">
            <h4 class="gs-passo-subtitulo">Informes cadastrados</h4>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>
        <div class="sys-cartao-corpo gs-lista-corpo">
            <ListaInformes {config} versao={versaoInformes}
                aoEditar={aoEditar} aoErro={aoErro} aoSucesso={excluiu} />
        </div>
    </details>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={registro ? 'Salvar informe' : 'Encaminhar informe'}
    mensagem={registro
        ? `Salvar as alterações do informe "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`
        : `Registrar o informe "${codigo.trim()}" do tipo "${tipoSelecionado?.name ?? ''}" e encaminhá-lo à primeira análise? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={registro ? 'Salvar' : 'Encaminhar'}
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-if-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Informe_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>
