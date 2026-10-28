<script lang="ts">
    /**
     * Etapa Modelo de informe do fluxo de informes (§11).
     *
     * O modelo define o **tipo de fluxo** (a fila de tarefas do informe) e as áreas
     * de texto que o formulário do informe reproduz. As áreas são copiadas para o
     * informe no encaminhamento (snapshot), então editar o modelo depois não muda os
     * informes já enviados.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModeloInforme, TarefaEnquete } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    type TipoInforme = { id: number; name: string; code: string; tarefas: TarefaEnquete[] };

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Modelo em edição carregado pela lista; nulo cria um novo. */
        registro?: ModeloInforme | null;
        aoCancelar?: () => void;
    } = $props();

    /** Sigla do modelo: máximo de 5 caracteres, como o backend valida. */
    const MAX_SIGLA = 5;

    let nome = $state('');
    let sigla = $state('');
    let codigo = $state('');
    // Tipo de fluxo do modelo: define a fila de tarefas do informe que usar o modelo.
    let tipoid = $state(0);
    let tipos = $state<TipoInforme[]>([]);
    // Uma linha por área de texto; a ordem da lista é a ordem do formulário.
    let areas = $state<string[]>(['']);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);

    /** Carrega os tipos de fluxo e, na criação, o próximo código MINF. */
    onMount(async () => {
        const t = await operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey,
            'fluxo_tipo_listar');
        if (t.ok) {
            tipos = t.tipos;
        } else {
            erro = t.error;
        }
        if (registro) {
            nome = registro.name;
            sigla = registro.sigla ?? '';
            codigo = registro.code;
            tipoid = registro.tipoid ?? 0;
            areas = registro.areas.length ? registro.areas.map((area) => area.nome) : [''];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modelotexto' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = erro || c.error;
        }
    });

    function adicionarArea(): void {
        areas = [...areas, ''];
    }

    function removerArea(indice: number): void {
        areas = areas.filter((_, atual) => atual !== indice);
    }

    /** Valida nome, sigla, código, tipo de fluxo e áreas antes da confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim() || !codigo.trim()) {
            erro = 'Preencha o nome do modelo de informe.';
            return;
        }
        if (!tipoid) {
            erro = 'Escolha o tipo de fluxo do modelo.';
            return;
        }
        if (sigla.trim().length > MAX_SIGLA) {
            erro = `A sigla deve ter no máximo ${MAX_SIGLA} caracteres.`;
            return;
        }
        if (areas.some((area) => area.trim() === '')) {
            erro = 'Preencha o nome de todas as áreas de texto ou remova a linha em branco.';
            return;
        }
        confirmar = true;
    }

    /** Grava o modelo; a API revalida o tipo de fluxo, a sigla e as áreas. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const lista = areas.map((area) => area.trim()).filter((area) => area !== '');
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modelo_texto_salvar', {
            id: registro?.id ?? 0,
            name: nome.trim(),
            sigla: sigla.trim(),
            code: codigo.trim(),
            tipoid,
            areas: lista.map((areaNome) => ({ nome: areaNome })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modelo de informe salvo.');
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo MINF para não tentar gravar o mesmo código de novo. O tipo de fluxo
        // fica escolhido, porque é comum cadastrar vários modelos para o mesmo fluxo.
        nome = '';
        sigla = '';
        areas = [''];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modelotexto' });
        codigo = c.ok ? c.codigo : '';
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Modelo de informe' : 'Novo: Modelo de informe'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-im-nome">Nome</label>
            <input id="gs-im-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-im-sigla">Sigla</label>
            <input id="gs-im-sigla" class="sys-input" type="text" maxlength={MAX_SIGLA}
                bind:value={sigla} />
            <p class="sys-muted">Opcional, até {MAX_SIGLA} caracteres.</p>

            <label class="sys-label" for="gs-im-codigo">Código</label>
            <input id="gs-im-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como MINF + 4 números.</p>

            <label class="sys-label" for="gs-im-tipo">Tipo de fluxo</label>
            <select id="gs-im-tipo" class="sys-select" required bind:value={tipoid}>
                <option value={0}>Selecione o tipo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>
            <p class="sys-muted">
                O tipo define quem analisa e arquiva: o informe que usar este modelo entra na fila dele. No informe
                encaminhado o fluxo não muda — editar o modelo depois vale só para os próximos.
            </p>
            {#if tipos.length === 0}
                <p class="sys-muted">
                    Nenhum tipo de fluxo cadastrado. Cadastre um em
                    <strong>Novo tipo de fluxo, check-list e legenda</strong> para poder salvar o modelo.
                </p>
            {/if}
            {#if tipoSelecionado && tipoSelecionado.tarefas.length}
                <ul class="gs-fluxo-lista" aria-label={`Fluxo do tipo ${tipoSelecionado.name}`}>
                    {#each tipoSelecionado.tarefas as tarefa, indice (indice)}
                        <li>
                            {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                            — {tarefa.usuario ?? 'responsável não informado'}
                        </li>
                    {/each}
                </ul>
            {/if}

            <fieldset class="gs-itens">
                <legend>Áreas de texto</legend>
                {#each areas as area, indice (indice)}
                    <div class="gs-item-linha">
                        <span class="sys-muted gs-item-numero">{indice + 1}.</span>
                        <input class="sys-input gs-item-campo" type="text" required maxlength="100"
                            placeholder="Nome da área de texto"
                            aria-label={`Nome da área de texto ${indice + 1}`} bind:value={areas[indice]} />
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm"
                            disabled={areas.length <= 1} onclick={() => removerArea(indice)}>
                            Remover<span class="sr-only"> a área {indice + 1}</span>
                        </button>
                    </div>
                {/each}
                <div class="gs-rodape">
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={adicionarArea}>
                        Acrescentar área de texto
                    </button>
                </div>
            </fieldset>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modelo de informe"
    mensagem={`Salvar o modelo "${nome.trim()}" com ${areas.filter((area) => area.trim() !== '').length} área(s) de texto? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-itens {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-itens legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-item-linha {
        display: flex;
        gap: 0.5rem;
        align-items: center;
    }
    .gs-item-numero {
        min-width: 1.5rem;
        text-align: right;
    }
    .gs-item-campo {
        flex: 1 1 auto;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
