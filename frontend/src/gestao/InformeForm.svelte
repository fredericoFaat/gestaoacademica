<script lang="ts">
    /**
     * Etapa Informe do fluxo de informes (§11).
     *
     * O **modelo de fluxo não é escolhido aqui**: ele vem do modelo de informe
     * selecionado (`informemodelotextoid`), que carrega o tipo e as áreas de texto.
     * A tela só mostra o fluxo do tipo do modelo, para conferência — o servidor
     * deriva o tipo do modelo na gravação.
     *
     * Os informes já encaminhados ficam no fim desta mesma etapa (a seção
     * Cadastrados não existe para ela), com exportação, edição e exclusão.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { CampoInforme, InformeResumo, ModeloInforme, TarefaEnquete } from './types';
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
    let modelos = $state<ModeloInforme[]>([]);
    let codigo = $state('');
    // Modelo de check-list opcional: 0 encaminha o informe sem check-list.
    let informemodeloid = $state(0);
    // Modelo de informe (áreas de texto): define o formulário do registro.
    let informemodelotextoid = $state(0);
    // Uma área por linha do modelo, com o valor digitado (snapshot na gravação).
    let campos = $state<CampoInforme[]>([]);
    // Anexo: o SeletorAnexo (§6) guarda o arquivo e devolve o rascunho para a gravação.
    let seletorAnexo: ReturnType<typeof SeletorAnexo> | undefined = $state();
    let draftitemid = $state(0);
    let enviandoAnexo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let modeloSelecionado = $derived(modelos.find((modelo) => modelo.id === informemodelotextoid) ?? null);
    // O tipo do informe é o do modelo de informe escolhido: o modelo define o fluxo
    // (a etapa Informe não pede o tipo). No registro em edição o tipo já está copiado
    // e aparece como texto.
    let tipoid = $derived(!registro ? (modeloSelecionado?.tipoid ?? 0) : registro.tipoid);
    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    // A fila herdada vem junto do modelo de informe (tarefas + responsáveis); a
    // lista de tipos é o reserva quando o modelo antigo não a trouxer.
    let fluxoHerdado = $derived(modeloSelecionado?.tarefas ?? tipoSelecionado?.tarefas ?? []);
    let nomeFluxo = $derived(modeloSelecionado?.tiponome || tipoSelecionado?.name || '');

    /** Carrega os tipos, os modelos de informe e, na criação, o próximo código Informe_. */
    onMount(async () => {
        const [t, m, c] = await Promise.all([
            // Todos os modelos de fluxo: o fluxo mostrado é o do tipo do modelo
            // escolhido, mesmo quando o tipo é antigo e não está marcado para a
            // modalidade informe. A lista aqui é só de consulta — a gravação
            // continua derivando o tipo do modelo no servidor.
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey, 'fluxo_tipo_listar'),
            operationApi<{ modelos: ModeloInforme[] }>(config.apiUrl, config.sesskey, 'informe_modelo_texto_listar'),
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
            modelos = m.modelos;
        }
        if (registro) {
            // Edição: o código, o tipo e o modelo vêm do registro; o backend os preserva.
            codigo = registro.code;
            informemodeloid = registro.informemodeloid ?? 0;
            informemodelotextoid = registro.informemodelotextoid ?? 0;
            campos = (registro.campos ?? []).map((campo) => ({ ...campo }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /**
     * Troca de modelo: as áreas viram os campos do formulário. Os valores já
     * digitados são preservados quando a área tem o mesmo nome.
     */
    function trocarModelo(id: number): void {
        informemodelotextoid = id;
        const modelo = modelos.find((item) => item.id === id);
        const anteriores = new Map(campos.map((campo) => [campo.nome, campo.valor]));
        campos = (modelo?.areas ?? []).map((area) => ({
            ordem: area.ordem,
            nome: area.nome,
            // O tipo vem do modelo e define o desenho do campo (input ou textarea).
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
        if (!registro && !informemodelotextoid) {
            erro = 'Selecione o modelo de informe.';
            return;
        }
        if (!registro && !tipoid) {
            erro = 'O modelo de informe escolhido não tem modelo de fluxo. Edite-o na etapa Modelo de informe e escolha um modelo de fluxo.';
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
            informemodeloid,
            informemodelotextoid,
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
        informemodelotextoid = 0;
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
    {:else if !registro && modelos.length === 0}
        <p class="sys-vazio">
            Nenhum modelo de informe cadastrado. Cadastre um modelo na etapa
            <strong>Modelo de informe</strong> — ele traz o <strong>modelo de fluxo</strong>
            (quem analisa e arquiva) e os campos do formulário.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if registro}
                <span class="sys-label">Modelo de fluxo</span>
                <p>{registro.tipo || SEM_DATA}</p>
                <span class="sys-label">Modelo de check-list</span>
                <p>{registro.modelonome || 'Sem check-list'}</p>
                <span class="sys-label">Modelo de informe</span>
                <p>{registro.modelotextonome || 'Sem campos do informe'}</p>
                <p class="sys-muted">
                    O tipo, o fluxo, a check-list e o modelo não mudam depois do encaminhamento: o informe já percorre
                    a fila copiada do tipo e os campos copiados do modelo escolhido.
                </p>
            {:else}
                <label class="sys-label" for="gs-if-modelo">Modelo de informe</label>
                <select id="gs-if-modelo" class="sys-select" required
                    value={informemodelotextoid}
                    onchange={(evento) => trocarModelo(Number((evento.currentTarget as HTMLSelectElement).value))}>
                    <option value={0}>Selecione o modelo…</option>
                    {#each modelos as modelo (modelo.id)}
                        <option value={modelo.id}>
                            {modelo.name}{modelo.tiponome ? ` · ${modelo.tiponome}` : ''}
                        </option>
                    {/each}
                </select>
                <p class="sys-muted">
                    O modelo define o <strong>modelo de fluxo</strong> do informe — quem analisa e arquiva — e os
                    campos do formulário.
                </p>
                {#if modeloSelecionado && !modeloSelecionado.tipoid}
                    <div class="sys-alert sys-alert-error" role="alert">
                        O modelo de informe escolhido não tem modelo de fluxo. Edite-o na etapa
                        <strong>Modelo de informe</strong> e escolha um modelo de fluxo antes de encaminhar.
                    </div>
                {/if}
                <!-- Fluxo herdado do modelo, no desenho único da Nova enquete:
                     as tarefas na ordem e o responsável de cada uma. -->
                {#if fluxoHerdado.length > 0}
                    <FluxoTipo tarefas={fluxoHerdado}
                        rotulo={`Fluxo do modelo de fluxo${nomeFluxo ? ` “${nomeFluxo}”` : ' herdado'}`}
                        nota="O informe entra na caixa de entrada do responsável pela primeira análise e segue a ordem das tarefas até o arquivamento." />
                {/if}

                <!-- Modelo de check-list: componente único, compartilhado com a
                     publicação (§11). -->
                <SeletorChecklist {config} bind:modeloId={informemodeloid} sufixoId="if"
                    aoErro={(mensagem) => (erro = mensagem)} />
            {/if}

            {#if campos.length > 0}
                <fieldset class="gs-campos-modelo">
                    <legend>Campos do informe do modelo {modeloSelecionado?.name ?? registro?.modelotextonome ?? ''}</legend>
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
    .gs-campos-modelo {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-campos-modelo legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
</style>
