<script lang="ts">
    /**
     * Seção Acesso do informe: o mesmo envio da etapa Informe, em tela única (§12).
     *
     * A **modalidade de fluxo não é escolhida aqui**: vem da **modalidade de informe**
     * escolhida, que carrega o tipo (a fila de tarefas) e as áreas de texto — o mesmo
     * contrato de `informe_salvar` da etapa Informe, sem os atalhos nem as etapas do
     * drawer. O código é validado, o fluxo herdado aparece antes do envio e a
     * modalidade sem modalidade de fluxo bloqueia o encaminhamento, como no Novo.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { CampoInforme, ModalidadeInforme } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: recarrega as listas e mostra o toast. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    // Modalidades de informe (MINF): trazem a modalidade de fluxo e as áreas de texto.
    let modalidadesTexto = $state<ModalidadeInforme[]>([]);
    let codigo = $state('');
    let informemodalidadetextoid = $state(0);
    // Modalidade de check-list opcional: 0 envia o informe sem check-list.
    let informemodalidadeid = $state(0);
    // Uma área por linha da modalidade de informe, com o valor digitado (snapshot no envio).
    let campos = $state<CampoInforme[]>([]);
    // Anexo: o SeletorAnexo (§6) guarda o arquivo e devolve o rascunho para a gravação.
    let seletorAnexo: ReturnType<typeof SeletorAnexo> | undefined = $state();
    let draftitemid = $state(0);
    let enviandoAnexo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let modalidadeTextoSelecionado = $derived(
        modalidadesTexto.find((modalidade) => modalidade.id === informemodalidadetextoid) ?? null,
    );
    // A fila herdada vem junto da modalidade de informe (tarefas + responsáveis) e é
    // mostrada antes do envio, como no Informe; o nome do fluxo acompanha a fila.
    let fluxoHerdado = $derived(modalidadeTextoSelecionado?.tarefas ?? []);
    let nomeFluxo = $derived(modalidadeTextoSelecionado?.tiponome || '');

    /** Modalidades de informe e, para o novo registro, o código Informe_. */
    onMount(async () => {
        const [mt, c] = await Promise.all([
            operationApi<{ modalidades: ModalidadeInforme[] }>(config.apiUrl, config.sesskey, 'informe_modalidade_texto_listar'),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' }),
        ]);
        carregando = false;
        if (!mt.ok) {
            erro = mt.error;
        } else {
            modalidadesTexto = mt.modalidades;
        }
        if (c.ok) codigo = c.codigo;
    });

    /** Troca de modalidade de informe: as áreas viram os campos do formulário. */
    function trocarModalidadeTexto(id: number): void {
        informemodalidadetextoid = id;
        erro = '';
        const modalidade = modalidadesTexto.find((item) => item.id === id);
        const anteriores = new Map(campos.map((campo) => [campo.nome, campo.valor]));
        campos = (modalidade?.areas ?? []).map((area) => ({
            ordem: area.ordem,
            nome: area.nome,
            // O tipo vem da modalidade e define o desenho do campo (input ou textarea).
            tipo: area.tipo ?? 'texto',
            valor: anteriores.get(area.nome) ?? '',
        }));
    }

    /** Valida o essencial (código, modalidade e o fluxo da modalidade) e abre a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título do informe.';
            return;
        }
        if (!informemodalidadetextoid) {
            erro = 'Escolha a modalidade de informe.';
            return;
        }
        if (!modalidadeTextoSelecionado?.tipoid) {
            erro = 'A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa Modalidade de informe e escolha uma modalidade de fluxo.';
            return;
        }
        confirmar = true;
    }

    /** Grava o informe: o backend deriva o tipo da modalidade e copia o fluxo dele (§11). */
    async function enviar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            id: 0,
            title: codigo.trim(),
            informemodalidadetextoid,
            informemodalidadeid,
            campos: campos.map((campo) => ({ nome: campo.nome, valor: campo.valor })),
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
        informemodalidadetextoid = 0;
        campos = [];
        informemodalidadeid = 0;
        seletorAnexo?.limpar();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }

    /** Limpar: zera o preenchimento e volta a escolher a modalidade. */
    function limpar(): void {
        erro = '';
        informemodalidadetextoid = 0;
        campos = [];
        informemodalidadeid = 0;
        seletorAnexo?.limpar();
    }
</script>

<!-- Formulário alternativo de envio: escolhe a modalidade de informe (que traz o tipo
     de fluxo e as áreas de texto), descreve, anexa e encaminha ao fluxo do tipo,
     com o mesmo contrato de informe_salvar (AGENTS.md §8, §11 e §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true"><IconeInforme /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar informe</h3>
            <p class="sys-muted">Solicite um serviço ou encaminhe um informe de forma rápida e simples.</p>
        </div>
    </header>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modalidadesTexto.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de informe cadastrada. Cadastre uma modalidade na etapa <strong>Modalidade de informe</strong>:
            ela traz a modalidade de fluxo (quem analisa e arquiva) e as áreas de texto do formulário.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de informe
                </legend>
                <p class="sys-muted">
                    Escolha a modalidade: ela define a modalidade de fluxo do informe — quem analisa e arquiva — e os
                    campos do informe que você preenche abaixo.
                </p>
                <select id="gs-acesso-modalidade-texto" class="sys-selecao" required aria-required="true"
                    aria-label="Modalidade de informe"
                    value={informemodalidadetextoid}
                    onchange={(evento) => trocarModalidadeTexto(Number((evento.currentTarget as HTMLSelectElement).value))}>
                    <option value="" disabled>Selecione a modalidade…</option>
                    {#each modalidadesTexto as modalidade (modalidade.id)}
                        <!-- Um único Título da modalidade de informe: `name` e `title`
                             chegam com o mesmo valor e a modalidade de fluxo aparece
                             na prévia logo abaixo. -->
                        <option value={modalidade.id}>{modalidade.title}</option>
                    {/each}
                </select>
                {#if modalidadeTextoSelecionado && !modalidadeTextoSelecionado.tipoid}
                    <Alerta tom="erro" papel="alert">
                        A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa
                        <strong>Modalidade de informe</strong> e escolha uma modalidade de fluxo antes de enviar.
                    </Alerta>
                {/if}
                {#if fluxoHerdado.length > 0}
                    <!-- Um único Título da modalidade de fluxo: só o nome do fluxo
                         herdado, sem repetir a frase "Fluxo da modalidade de fluxo"
                         nem o código no seletor acima. -->
                    <FluxoTipo tarefas={fluxoHerdado}
                        rotulo={nomeFluxo || 'Fluxo da modalidade de fluxo'}
                        nota="O informe entra na caixa de entrada do responsável pela primeira análise e segue a ordem das tarefas até o arquivamento." />
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Check-list (opcional)
                </legend>
                <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="acesso-if"
                    aoErro={(mensagem) => (erro = mensagem)} />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Informações do informe
                </legend>
                {#if campos.length > 0}
                    <!-- O Título da modalidade já está no seletor do bloco 1: aqui
                         só os campos, para o mesmo Título não aparecer duas vezes. -->
                    <p class="gs-acesso-fluxo-titulo">Campos do informe</p>
                    {#each campos as campo, indice (campo.nome)}
                        <label class="sys-label" for={`gs-acesso-area-${indice}`}>{campo.nome}</label>
                        {#if campo.tipo === 'input'}
                            <input id={`gs-acesso-area-${indice}`} class="sys-campo" type="text" required maxlength="255"
                                bind:value={campos[indice].valor} />
                        {:else}
                            <textarea id={`gs-acesso-area-${indice}`} class="sys-area-texto" rows="4" required
                                bind:value={campos[indice].valor}></textarea>
                        {/if}
                    {/each}
                {:else if modalidadeTextoSelecionado}
                    <p class="sys-muted">A modalidade escolhida não tem campos do informe.</p>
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

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando || enviandoAnexo}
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
    mensagem={`Registrar o informe "${codigo.trim()}" do tipo "${nomeFluxo}" e encaminhá-lo à primeira análise? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Enviar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-acesso-if-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Informe_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>
