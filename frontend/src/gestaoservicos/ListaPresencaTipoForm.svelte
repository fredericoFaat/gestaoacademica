<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { TarefaEnquete, TarefaFila, TipoListaPresenca, Usuario } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FilaTarefas from './FilaTarefas.svelte';

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Tipo em edição carregado pela lista; nulo cria um novo. */
        registro?: TipoListaPresenca | null;
        aoCancelar?: () => void;
    } = $props();

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let tempolimite = $state(20);
    let usuarios = $state<Usuario[]>([]);
    let tarefas = $state<TarefaFila[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));

    /** Carrega usuários e, na criação, o próximo código TLPR. */
    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                    'lista_presenca_proximo_codigo', { campo: 'tipo' }),
        ]);
        carregando = false;
        if (u.ok) {
            usuarios = u.usuarios;
        } else {
            erro = u.error;
        }
        if (registro) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description ?? '';
            tempolimite = Number(registro.tempolimite ?? 0);
            tarefas = (registro.tarefas ?? []).map((tarefa: TarefaEnquete) => ({
                tipo: tarefa.tipo,
                userid: Number(tarefa.userid),
            }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Valida a fila e o tempo limite antes da confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim() || !codigo.trim()) {
            erro = 'Preencha o nome e o código do tipo de lista de presença.';
            return;
        }
        if (tempolimite <= 0) {
            erro = 'Informe o tempo limite em minutos (maior que zero).';
            return;
        }
        if (!tarefas.some((tarefa) => tarefa.tipo === 'analise')) {
            erro = 'Adicione ao menos uma tarefa de análise.';
            return;
        }
        if (!temArquivamento) {
            erro = 'Adicione a tarefa de arquivamento: ela é obrigatória.';
            return;
        }
        if (tarefas.some((tarefa) => tarefa.userid <= 0)) {
            erro = 'Vincule um responsável a cada tarefa.';
            return;
        }
        confirmar = true;
    }

    /** Grava o tipo e a fila; a API reforça as mesmas regras. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_salvar', {
            entidade: 'tipo',
            id: registro?.id,
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao,
            tempolimite,
            tarefas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Tipo de lista de presença salvo.');
        if (!registro) {
            nome = '';
            descricao = '';
            tempolimite = 20;
            tarefas = [];
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'lista_presenca_proximo_codigo', { campo: 'tipo' });
            codigo = c.ok ? c.codigo : '';
        }
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Tipo de lista de presença' : 'Novo: Tipo de lista de presença'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-lpt-nome">Nome</label>
            <input id="gs-lpt-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-lpt-codigo">Código</label>
            <input id="gs-lpt-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como TLPR + 4 números.</p>

            <label class="sys-label" for="gs-lpt-descricao">Descrição</label>
            <textarea id="gs-lpt-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <label class="sys-label" for="gs-lpt-tempo">Tempo limite (em minutos)</label>
            <input id="gs-lpt-tempo" class="sys-input" type="number" min="1" max="1440" required
                bind:value={tempolimite} />
            <p class="sys-muted">
                Depois do início do primeiro evento selecionado, o docente tem esse tempo para montar a lista.
            </p>

            <FilaTarefas {usuarios} bind:tarefas prefixo="gs-lpt" />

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
    titulo="Salvar tipo de lista de presença"
    mensagem={`Salvar o tipo "${nome.trim()}" com ${tarefas.length} tarefa(s) e tempo limite de ${tempolimite} minuto(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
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
</style>
