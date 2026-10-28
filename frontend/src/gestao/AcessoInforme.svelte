<script lang="ts">
    /**
     * Seção Acesso do informe: o mesmo envio da etapa Informe, em tela única (§12).
     *
     * O **tipo de fluxo não é escolhido aqui**: vem do **modelo de informe**
     * escolhido, que carrega o tipo (a fila de tarefas) e as áreas de texto. É o
     * mesmo contrato de `informe_salvar` da etapa Informe — o servidor deriva o tipo
     * do modelo —, sem os atalhos nem as etapas do drawer.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { CampoInforme, ModeloChecklistInforme, ModeloInforme, TarefaEnquete } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';

    type TipoInforme = { id: number; name: string; code: string; tarefas: TarefaEnquete[] };

    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: recarrega as listas e mostra o toast. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let tipos = $state<TipoInforme[]>([]);
    // Modelos de informe (MINF): trazem o tipo de fluxo e as áreas de texto.
    let modelosTexto = $state<ModeloInforme[]>([]);
    // Modelos de check-list (MCLS), opcionais.
    let modelos = $state<ModeloChecklistInforme[]>([]);
    let codigo = $state('');
    let informemodelotextoid = $state(0);
    // Modelo de check-list opcional: 0 envia o informe sem check-list.
    let informemodeloid = $state(0);
    // Uma área por linha do modelo de informe, com o valor digitado (snapshot no envio).
    let campos = $state<CampoInforme[]>([]);
    let descricao = $state('');
    // Anexo: o SeletorAnexo (§6) guarda o arquivo e devolve o rascunho para a gravação.
    let seletorAnexo: ReturnType<typeof SeletorAnexo> | undefined = $state();
    let draftitemid = $state(0);
    let enviandoAnexo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let modeloTextoSelecionado = $derived(
        modelosTexto.find((modelo) => modelo.id === informemodelotextoid) ?? null,
    );
    let modeloSelecionado = $derived(modelos.find((modelo) => modelo.id === informemodeloid) ?? null);
    // Fluxo do tipo do modelo escolhido: mostra quem analisa e arquiva antes de enviar.
    let tipoSelecionado = $derived(
        tipos.find((tipo) => tipo.id === modeloTextoSelecionado?.tipoid) ?? null,
    );

    /** Modelos de informe, modelos de check-list e, para o novo registro, o código IFME. */
    onMount(async () => {
        const [t, mt, m, c] = await Promise.all([
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey, 'fluxo_tipo_listar',
                { modalidade: 'informe' }),
            operationApi<{ modelos: ModeloInforme[] }>(config.apiUrl, config.sesskey, 'informe_modelo_texto_listar'),
            operationApi<{ modelos: ModeloChecklistInforme[] }>(config.apiUrl, config.sesskey, 'informe_modelo_listar'),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' }),
        ]);
        carregando = false;
        if (!t.ok) {
            erro = t.error;
        } else {
            tipos = t.tipos;
        }
        if (!mt.ok) {
            erro = erro || mt.error;
        } else {
            modelosTexto = mt.modelos;
        }
        if (m.ok) {
            modelos = m.modelos;
        }
        if (c.ok) codigo = c.codigo;
    });

    /** Troca de modelo de informe: as áreas viram os campos do formulário. */
    function trocarModeloTexto(id: number): void {
        informemodelotextoid = id;
        const modelo = modelosTexto.find((item) => item.id === id);
        const anteriores = new Map(campos.map((campo) => [campo.nome, campo.valor]));
        campos = (modelo?.areas ?? []).map((area) => ({
            ordem: area.ordem,
            nome: area.nome,
            // O tipo vem do modelo e define o desenho do campo (input ou textarea).
            tipo: area.tipo ?? 'texto',
            valor: anteriores.get(area.nome) ?? '',
        }));
    }

    /** Valida o essencial (modelo, tipo do modelo e descrição) e abre a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!informemodelotextoid) {
            erro = 'Escolha o modelo de informe.';
            return;
        }
        if (!tipoSelecionado) {
            erro = 'O modelo escolhido não tem tipo de fluxo. Edite o modelo na etapa Modelo de informe e escolha um tipo.';
            return;
        }
        if (!descricao.trim()) {
            erro = 'Descreva o informe antes de enviar.';
            return;
        }
        confirmar = true;
    }

    /** Grava o informe: o backend deriva o tipo do modelo e copia o fluxo dele (§11). */
    async function enviar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            id: 0,
            code: codigo.trim(),
            informemodelotextoid,
            informemodeloid,
            campos: campos.map((campo) => ({ nome: campo.nome, valor: campo.valor })),
            description: descricao,
            draftitemid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Informe encaminhado para a primeira análise do tipo.');
        await reiniciar();
    }

    /** Deixa o formulário pronto para o próximo envio, com o código novo. */
    async function reiniciar(): Promise<void> {
        informemodelotextoid = 0;
        campos = [];
        informemodeloid = 0;
        descricao = '';
        seletorAnexo?.limpar();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }

    /** Limpar: zera o preenchimento e volta a escolher o modelo. */
    function limpar(): void {
        erro = '';
        informemodelotextoid = 0;
        campos = [];
        informemodeloid = 0;
        descricao = '';
        seletorAnexo?.limpar();
    }
</script>

<!-- Formulário alternativo de envio: escolhe o modelo de informe (que traz o tipo
     de fluxo e as áreas de texto), descreve, anexa e encaminha ao fluxo do tipo,
     com o mesmo contrato de informe_salvar (AGENTS.md §8, §11 e §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true"><IconeInforme /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar informe</h3>
            <p class="sys-muted">Solicite um serviço ou encaminhe um informe de forma rápida e simples.</p>
        </div>
        <ul class="gs-acesso-selos" aria-label="Vantagens do envio">
            <li>Rápido</li>
            <li>Fácil</li>
            <li>Seguro</li>
        </ul>
    </header>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modelosTexto.length === 0}
        <p class="sys-vazio">
            Nenhum modelo de informe cadastrado. Cadastre um modelo na etapa <strong>Modelo de informe</strong>:
            ele traz o tipo de fluxo (quem analisa e arquiva) e as áreas de texto do formulário.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modelo de informe
                </legend>
                <p class="sys-muted">
                    Escolha o modelo: ele define o tipo de fluxo do informe — quem analisa e arquiva — e os
                    campos do informe que você preenche abaixo.
                </p>
                <select id="gs-acesso-modelo-texto" class="sys-select" required aria-label="Modelo de informe"
                    value={informemodelotextoid}
                    onchange={(evento) => trocarModeloTexto(Number((evento.currentTarget as HTMLSelectElement).value))}>
                    <option value={0}>Selecione o modelo…</option>
                    {#each modelosTexto as modelo (modelo.id)}
                        <option value={modelo.id}>
                            {modelo.name} · {modelo.code}{modelo.tiponome ? ` · ${modelo.tiponome}` : ''}
                        </option>
                    {/each}
                </select>
                {#if modeloTextoSelecionado && !modeloTextoSelecionado.tipoid}
                    <div class="sys-alert sys-alert-error" role="alert">
                        O modelo escolhido não tem tipo de fluxo. Edite o modelo na etapa <strong>Modelo de informe</strong>
                        e escolha um tipo antes de enviar.
                    </div>
                {/if}
                {#if tipoSelecionado}
                    <div class="gs-acesso-fluxo">
                        <p class="gs-acesso-fluxo-titulo">Fluxo do tipo “{tipoSelecionado.name}”</p>
                        <ol class="gs-acesso-fluxo-lista">
                            {#each tipoSelecionado.tarefas as tarefa, indice (indice)}
                                <li>
                                    {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    — {tarefa.usuario ?? 'responsável não informado'}
                                </li>
                            {/each}
                        </ol>
                        <p class="sys-muted">
                            O informe entra na caixa de entrada do responsável pela primeira análise e segue a ordem
                            das tarefas até o arquivamento.
                        </p>
                    </div>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Check-list (opcional)
                </legend>
                <p class="sys-muted">
                    Escolha um modelo para levar os itens para o informe. Os itens são copiados no envio e
                    marcados pelo responsável pela etapa atual.
                </p>
                <select id="gs-acesso-modelo" class="sys-select" aria-label="Modelo de check-list"
                    bind:value={informemodeloid}>
                    <option value={0}>Sem check-list</option>
                    {#each modelos as modelo (modelo.id)}
                        <option value={modelo.id}>{modelo.name} · {modelo.code}</option>
                    {/each}
                </select>
                {#if modeloSelecionado}
                    <div class="gs-acesso-fluxo">
                        <p class="gs-acesso-fluxo-titulo">Itens de “{modeloSelecionado.name}”</p>
                        <ol class="gs-acesso-fluxo-lista">
                            {#each modeloSelecionado.itens as item (item.ordem)}
                                <li>{item.texto}</li>
                            {/each}
                        </ol>
                    </div>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Informações do informe
                </legend>
                <label class="sys-label" for="gs-acesso-descricao">Descrição</label>
                <textarea id="gs-acesso-descricao" class="sys-textarea" rows="5" required
                    placeholder="Descreva o motivo, os detalhes e, se precisar, os prazos e as observações."
                    bind:value={descricao}></textarea>

                {#if campos.length > 0}
                    <p class="gs-acesso-fluxo-titulo">
                        Campos do informe do modelo {modeloTextoSelecionado?.name ?? ''}
                    </p>
                    {#each campos as campo, indice (campo.nome)}
                        <label class="sys-label" for={`gs-acesso-area-${indice}`}>{campo.nome}</label>
                        {#if campo.tipo === 'input'}
                            <input id={`gs-acesso-area-${indice}`} class="sys-input" type="text" maxlength="255"
                                bind:value={campos[indice].valor} />
                        {:else}
                            <textarea id={`gs-acesso-area-${indice}`} class="sys-textarea" rows="4"
                                bind:value={campos[indice].valor}></textarea>
                        {/if}
                    {/each}
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">4</span> Arquivos (opcional)
                </legend>
                <SeletorAnexo {config} bind:this={seletorAnexo} bind:draftitemid bind:enviando={enviandoAnexo}
                    rotulo="Anexo (opcional, até 10 MB)"
                    dica="PDF, DOC, DOCX, ODT, JPG ou PNG. O informe pode ser encaminhado sem anexo."
                    aoErro={(mensagem) => (erro = mensagem)} aoEscolher={() => (erro = '')} />
            </fieldset>

            <p class="gs-acesso-codigo">
                Código do registro: <strong>{codigo || '—'}</strong>
                <span class="sys-muted">gerado automaticamente (IFME + 4 números)</span>
            </p>

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-btn sys-btn-outline" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || enviandoAnexo}
                    aria-busy={salvando}>
                    Enviar informe
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Enviar informe"
    mensagem={`Registrar o informe "${codigo.trim()}" do tipo "${tipoSelecionado?.name ?? ''}" e encaminhá-lo à primeira análise? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Enviar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
/>
