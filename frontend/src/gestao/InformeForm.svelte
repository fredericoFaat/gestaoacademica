<script lang="ts">
    /**
     * Etapa Informe do fluxo de informes (§11).
     *
     * A **modalidade de fluxo não é escolhida aqui**: ela vem da modalidade de informe
     * selecionado (`informemodalidadetextoid`), que carrega o tipo e as áreas de texto.
     * A tela só mostra o fluxo do tipo da modalidade, para conferência — o servidor
     * deriva o tipo da modalidade na gravação.
     *
     * Os informes já encaminhados ficam no fim desta mesma etapa (a seção
     * Cadastrados não existe para ela), com exportação, edição e exclusão.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { CampoInforme, InformeResumo, ModalidadeInforme, TarefaEnquete } from './types';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import ListaInformes from './ListaInformes.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';

    type TipoInforme = { id: number; name: string; code: string; tarefas: TarefaEnquete[] };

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
    // O tipo do informe é o da modalidade de informe escolhida: a modalidade define o fluxo
    // (a etapa Informe não pede o tipo). No registro em edição o tipo já está copiado
    // e aparece como texto.
    let tipoid = $derived(!registro ? (modalidadeSelecionado?.tipoid ?? 0) : registro.tipoid);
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
            codigo = registro.code;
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
        if (!registro && !informemodalidadetextoid) {
            erro = 'Selecione a modalidade de informe.';
            return;
        }
        if (!registro && !tipoid) {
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
            code: codigo.trim(),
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

    /** Deixa o formulário pronto para o próximo informe. */
    async function reiniciar(): Promise<void> {
        informemodalidadetextoid = 0;
        campos = [];
        seletorAnexo?.limpar();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Informe' : 'Novo: Informe'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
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
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if registro}
                <span class="sys-label">Modalidade de fluxo</span>
                <p>{registro.tipo || SEM_DATA}</p>
                <span class="sys-label">Modalidade de check-list</span>
                <p>{registro.modalidadenome || 'Sem check-list'}</p>
                <span class="sys-label">Modalidade de informe</span>
                <p>{registro.modalidadetextonome || 'Sem campos do informe'}</p>
                <p class="sys-muted">
                    O tipo, o fluxo, a check-list e a modalidade não mudam depois do encaminhamento: o informe já percorre
                    a fila copiada do tipo e os campos copiados da modalidade escolhida.
                </p>
            {:else}
                <label class="sys-label" for="gs-if-modalidade">Modalidade de informe</label>
                <select id="gs-if-modalidade" class="sys-select" required
                    value={informemodalidadetextoid}
                    onchange={(evento) => trocarModalidade(Number((evento.currentTarget as HTMLSelectElement).value))}>
                    <option value={0}>Selecione a modalidade…</option>
                    {#each modalidades as modalidade (modalidade.id)}
                        <option value={modalidade.id}>
                            {modalidade.name}{modalidade.tiponome ? ` · ${modalidade.tiponome}` : ''}
                        </option>
                    {/each}
                </select>
                <p class="sys-muted">
                    A modalidade define o <strong>modalidade de fluxo</strong> do informe — quem analisa e arquiva — e os
                    campos do formulário.
                </p>
                {#if modalidadeSelecionado && !modalidadeSelecionado.tipoid}
                    <div class="sys-alert sys-alert-error" role="alert">
                        A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa
                        <strong>Modalidade de informe</strong> e escolha uma modalidade de fluxo antes de encaminhar.
                    </div>
                {/if}
                <!-- Fluxo herdado da modalidade, no desenho único da Nova enquete:
                     as tarefas na ordem e o responsável de cada uma. -->
                {#if fluxoHerdado.length > 0}
                    <FluxoTipo tarefas={fluxoHerdado}
                        rotulo={`Fluxo da modalidade de fluxo${nomeFluxo ? ` “${nomeFluxo}”` : ' herdado'}`}
                        nota="O informe entra na caixa de entrada do responsável pela primeira análise e segue a ordem das tarefas até o arquivamento." />
                {/if}

                <!-- Modalidade de check-list: componente único, compartilhado com a
                     publicação (§11). -->
                <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="if"
                    aoErro={(mensagem) => (erro = mensagem)} />
            {/if}

            {#if campos.length > 0}
                <fieldset class="gs-campos-modalidade">
                    <legend>Campos do informe da modalidade {modalidadeSelecionado?.name ?? registro?.modalidadetextonome ?? ''}</legend>
                    {#each campos as campo, indice (campo.nome)}
                        <label class="sys-label" for={`gs-if-area-${indice}`}>{campo.nome}</label>
                        {#if campo.tipo === 'input'}
                            <input id={`gs-if-area-${indice}`} class="sys-input" type="text" required maxlength="255"
                                bind:value={campos[indice].valor} />
                        {:else}
                            <textarea id={`gs-if-area-${indice}`} class="sys-textarea" rows="4" required
                                bind:value={campos[indice].valor}></textarea>
                        {/if}
                    {/each}
                </fieldset>
            {/if}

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

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary"
                    disabled={salvando || enviandoAnexo} aria-busy={salvando}>
                    {registro ? 'Salvar alterações' : 'Encaminhar informe'}
                </button>
            </div>
        </form>

        <!-- Informes cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, edição e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Informes cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Informes cadastrados</h4>
            <ListaInformes {config} versao={versaoInformes} {aoEditar} {aoErro}
                aoSucesso={excluiu} />
        </section>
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

<style>
    .gs-campos-modalidade {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-campos-modalidade legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
</style>
