<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalheEnquete, TarefaEnquete, Usuario } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    type Tarefa = { tipo: 'analise' | 'arquivamento'; userid: number };

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Tipo em edição carregado pela lista; nulo cria um novo. */
        registro?: DetalheEnquete | null;
        aoCancelar?: () => void;
    } = $props();

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let usuarios = $state<Usuario[]>([]);
    let tarefas = $state<Tarefa[]>([]);
    let tipoNova = $state<'analise' | 'arquivamento'>('analise');
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));
    let podeAdicionar = $derived(!temArquivamento);

    /** Carrega usuários e, na criação, o próximo código TIFM. */
    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'tipo' }),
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
            tarefas = (registro.tarefas ?? []).map((tarefa: TarefaEnquete) => ({
                tipo: tarefa.tipo,
                userid: Number(tarefa.userid),
            }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Adiciona uma tarefa ao fim da fila; o arquivamento só entra depois de uma análise. */
    function adicionar(): void {
        if (!podeAdicionar) return;
        if (tipoNova === 'arquivamento' && !tarefas.some((tarefa) => tarefa.tipo === 'analise')) return;
        tarefas = [...tarefas, { tipo: tipoNova, userid: 0 }];
        // Depois do arquivamento a fila fecha: a única próxima tarefa possível seria análise.
        if (tipoNova === 'arquivamento') tipoNova = 'analise';
    }

    /** Remove a tarefa pelo índice; sem arquivamento a fila volta a aceitar tarefas. */
    function remover(indice: number): void {
        tarefas = tarefas.filter((_, i) => i !== indice);
    }

    /** Valida a fila antes de abrir a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim() || !codigo.trim()) {
            erro = 'Preencha o nome e o código do tipo de informe.';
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
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_tipo_salvar', {
            id: registro?.id,
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao,
            tarefas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Tipo de informe salvo.');
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo TIFM para não tentar gravar o mesmo código de novo.
        if (!registro) {
            nome = '';
            descricao = '';
            tarefas = [];
            tipoNova = 'analise';
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'informe_proximo_codigo', { campo: 'tipo' });
            codigo = c.ok ? c.codigo : '';
        }
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Tipo de informe' : 'Novo: Tipo de informe'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-it-nome">Nome</label>
            <input id="gs-it-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-it-codigo">Código</label>
            <input id="gs-it-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como TIFM + 4 números.</p>

            <label class="sys-label" for="gs-it-descricao">Descrição</label>
            <textarea id="gs-it-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <fieldset class="gs-tarefas">
                <legend>Tarefas do fluxo</legend>
                {#if tarefas.length === 0}
                    <p class="sys-muted">Nenhuma tarefa adicionada. A primeira tarefa deve ser de análise.</p>
                {:else}
                    <ol class="gs-tarefas-lista">
                        {#each tarefas as tarefa, indice (indice)}
                            <li class="gs-tarefa">
                                <span class="gs-tarefa-tipo">
                                    {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                </span>
                                <label class="sr-only" for={`gs-it-responsavel-${indice}`}>
                                    Responsável pela tarefa {indice + 1}
                                </label>
                                <select id={`gs-it-responsavel-${indice}`} class="sys-select"
                                    bind:value={tarefa.userid}>
                                    <option value={0}>Selecione o responsável…</option>
                                    {#each usuarios as usuario (usuario.id)}
                                        <option value={usuario.id}>{usuario.nome} · {usuario.email}</option>
                                    {/each}
                                </select>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => remover(indice)}>
                                    Remover<span class="sr-only"> tarefa {indice + 1}</span>
                                </button>
                            </li>
                        {/each}
                    </ol>
                {/if}

                {#if podeAdicionar}
                    <div class="gs-tarefa">
                        <label class="gs-tarefa-rotulo" for="gs-it-nova-tarefa">Nova tarefa</label>
                        <select id="gs-it-nova-tarefa" class="sys-select" bind:value={tipoNova}>
                            <option value="analise">Análise</option>
                            <option value="arquivamento">Arquivamento</option>
                        </select>
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={adicionar}
                            disabled={tipoNova === 'arquivamento' && !tarefas.some((t) => t.tipo === 'analise')}>
                            Adicionar tarefa
                        </button>
                    </div>
                {:else}
                    <p class="sys-muted">
                        O arquivamento é a última tarefa: depois de adicionado, não é possível inserir novas tarefas.
                    </p>
                {/if}
                <p class="sys-muted">
                    Podem existir uma ou mais análises, na ordem exibida, e exatamente um arquivamento.
                </p>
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
    titulo="Salvar tipo de informe"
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
    .gs-tarefas {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-tarefas legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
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
    .gs-tarefa-tipo,
    .gs-tarefa-rotulo {
        min-width: 7.5rem;
        font-weight: 600;
    }
    /* Todas as linhas de tarefa (inclusive a de nova tarefa) usam a mesma largura de seletor. */
    .gs-tarefa .sys-select {
        flex: 1 1 12rem;
        min-width: 10rem;
    }
</style>
