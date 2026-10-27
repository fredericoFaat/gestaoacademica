<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalhePublicacao, TarefaEnquete, TarefaFila, Usuario } from './types';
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
        registro?: DetalhePublicacao | null;
        aoCancelar?: () => void;
    } = $props();

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let usuarios = $state<Usuario[]>([]);
    let tarefas = $state<TarefaFila[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Contador de geração do código: descarta a resposta atrasada de *_proximo_codigo
    // para não trocar o código do registro em edição (AGENTS.md §6).
    let geracao = 0;

    let temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));

    /** Carrega usuários e, na criação, o próximo código TPBL. */
    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'publicacao_proximo_codigo', { campo: 'tipo' }),
        ]);
        carregando = false;
        if (u.ok) {
            usuarios = u.usuarios;
        } else {
            erro = u.error;
        }
        if (registro) {
            nome = registro.name;
            codigo = registro.code ?? '';
            descricao = registro.description ?? '';
            tarefas = (registro.tarefas ?? []).map((tarefa: TarefaEnquete) => ({
                tipo: tarefa.tipo,
                userid: Number(tarefa.userid),
            }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Valida a fila antes de abrir a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim()) {
            erro = 'Preencha o nome do tipo de publicação.';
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
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'tipo',
            id: registro?.id,
            name: nome.trim(),
            description: descricao,
            tarefas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Tipo de publicação salvo.');
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo TPBL para não tentar gravar o mesmo código de novo.
        if (!registro) {
            const minha = ++geracao;
            nome = '';
            descricao = '';
            tarefas = [];
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'publicacao_proximo_codigo', { campo: 'tipo' });
            if (minha === geracao && c.ok) {
                codigo = c.codigo;
            }
        }
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Tipo de publicação' : 'Novo: Tipo de publicação'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-pt-nome">Nome</label>
            <input id="gs-pt-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-pt-codigo">Código</label>
            <input id="gs-pt-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como TPBL + 4 números.</p>

            <label class="sys-label" for="gs-pt-descricao">Descrição</label>
            <textarea id="gs-pt-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <FilaTarefas {usuarios} bind:tarefas prefixo="gs-pt" />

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
    titulo="Salvar tipo de publicação"
    mensagem={`Salvar o tipo "${nome.trim()}" com ${tarefas.length} tarefa(s) no fluxo? A ação será registrada no histórico de auditoria.`}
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
