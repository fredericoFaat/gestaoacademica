<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { InformeResumo, TarefaEnquete } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';

    type TipoInforme = { id: number; name: string; code: string; tarefas: TarefaEnquete[] };

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Informe em edição carregado pela lista; nulo encaminha um novo. */
        registro?: InformeResumo | null;
        aoCancelar?: () => void;
    } = $props();

    let tipos = $state<TipoInforme[]>([]);
    let codigo = $state('');
    let tipoid = $state(0);
    let descricao = $state('');
    // Anexo: o SeletorAnexo (§6) guarda o arquivo e devolve o rascunho para a gravação.
    let seletorAnexo: ReturnType<typeof SeletorAnexo> | undefined = $state();
    let draftitemid = $state(0);
    let enviandoAnexo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);

    /** Carrega os tipos de informe e, na criação, o próximo código IFME. */
    onMount(async () => {
        const [t, c] = await Promise.all([
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey, 'informe_tipo_listar'),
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
        if (registro) {
            // Edição: o código e o tipo vêm do registro; o backend preserva os dois.
            codigo = registro.code;
            tipoid = registro.tipoid;
            descricao = registro.description;
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Valida os campos (descrição obrigatória, anexo opcional) e abre a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o código do informe.';
            return;
        }
        if (!tipoid) {
            erro = 'Selecione o tipo do informe.';
            return;
        }
        if (!descricao.trim()) {
            erro = 'Preencha a descrição do informe.';
            return;
        }
        confirmar = true;
    }

    /**
     * Grava o informe. Na criação ele segue para a primeira análise do tipo; na
     * edição só a descrição e o anexo mudam (o fluxo já foi copiado do tipo).
     */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            id: registro?.id ?? 0,
            code: codigo.trim(),
            tipoid,
            description: descricao,
            draftitemid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (registro) {
            // A lista recarrega pelo App (§12); o formulário volta ao modo de criação.
            aoSalvo('Informe atualizado.');
            return;
        }
        aoSalvo('Informe encaminhado para a primeira análise do tipo.');
        await reiniciar();
    }

    /** Deixa o formulário pronto para o próximo informe. */
    async function reiniciar(): Promise<void> {
        descricao = '';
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
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Nenhum tipo de informe cadastrado. Cadastre um tipo na etapa <strong>Tipo de informe</strong> para poder
            encaminhar um informe.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-if-codigo">Código</label>
            <input id="gs-if-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como IFME + 4 números.</p>

            {#if registro}
                <span class="sys-label">Tipo de informe</span>
                <p>{registro.tipo || SEM_DATA}</p>
                <p class="sys-muted">
                    O tipo e o fluxo não mudam depois do encaminhamento: o informe já percorre a fila copiada
                    do tipo escolhido.
                </p>
            {:else}
                <label class="sys-label" for="gs-if-tipo">Tipo de informe</label>
                <select id="gs-if-tipo" class="sys-select" required bind:value={tipoid}>
                    <option value={0}>Selecione o tipo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                    {/each}
                </select>
            {/if}

            <label class="sys-label" for="gs-if-descricao">Descrição</label>
            <textarea id="gs-if-descricao" class="sys-textarea" rows="4" required bind:value={descricao}></textarea>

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

            {#if !registro && tipoSelecionado}
                <fieldset class="gs-fluxo">
                    <legend>Fluxo do tipo “{tipoSelecionado.name}”</legend>
                    <ol class="gs-fluxo-lista">
                        {#each tipoSelecionado.tarefas as tarefa, indice (indice)}
                            <li>
                                {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                — {tarefa.usuario ?? 'responsável não informado'}
                            </li>
                        {/each}
                    </ol>
                    <p class="sys-muted">
                        O informe entra na caixa de entrada do responsável pela primeira análise e segue a ordem
                        das tarefas até o arquivamento.
                    </p>
                </fieldset>
            {/if}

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
/>

<style>
    .gs-form,
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
    .gs-fluxo {
        display: grid;
        gap: 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-fluxo legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-fluxo-lista {
        margin: 0;
        padding-left: 1.2rem;
        font-size: 0.875rem;
    }
</style>
