<script lang="ts">
    import type { TarefaFila, Usuario } from '../lib/types';
    import { rotuloTipoEtapa } from '../lib/fluxo';

    /**
     * Editor da fila de tarefas de um tipo (análises em ordem e o arquivamento).
     *
     * Informe, aviso e lista de presença tinham o mesmo bloco copiado: a
     * lista com o responsável de cada etapa e o seletor de nova tarefa. As
     * regras de ordem (uma ou mais análises e exatamente um arquivamento por
     * último) valem para os três; o backend reforça as mesmas regras em
     * `tarefas::normalizar()`.
     */
    let {
        usuarios,
        tarefas = $bindable(),
        prefixo,
    }: {
        usuarios: Usuario[];
        tarefas: TarefaFila[];
        /** Prefixo dos ids do formulário, único por tela (ex.: `gs-it`). */
        prefixo: string;
    } = $props();

    let tipoNova = $state<'analise' | 'arquivamento'>('analise');

    let temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));
    let temAnalise = $derived(tarefas.some((tarefa) => tarefa.tipo === 'analise'));
    // Depois do arquivamento a fila fecha: a única próxima tarefa possível seria análise.
    let podeAdicionar = $derived(!temArquivamento);

    // Fila vazia é formulário limpo (inclusive depois de salvar): volta a primeira tarefa.
    $effect(() => {
        if (tarefas.length === 0) tipoNova = 'analise';
    });

    /** Adiciona uma tarefa ao fim da fila; o arquivamento só entra depois de uma análise. */
    function adicionar(): void {
        if (!podeAdicionar) return;
        if (tipoNova === 'arquivamento' && !temAnalise) return;
        tarefas = [...tarefas, { tipo: tipoNova, userid: 0 }];
        if (tipoNova === 'arquivamento') tipoNova = 'analise';
    }

    /** Remove a tarefa pelo índice; sem arquivamento a fila volta a aceitar tarefas. */
    function remover(indice: number): void {
        tarefas = tarefas.filter((_, i) => i !== indice);
    }
</script>

<fieldset class="gs-tarefas">
    <legend>Tarefas do fluxo</legend>
    {#if tarefas.length === 0}
        <p class="sys-muted">Nenhuma tarefa adicionada. A primeira tarefa deve ser de análise.</p>
    {:else}
        <ol class="gs-tarefas-lista">
            {#each tarefas as tarefa, indice (indice)}
                <li class="gs-tarefa">
                    <span class="gs-tarefa-tipo">
                        {indice + 1}. {rotuloTipoEtapa(tarefa.tipo)}
                    </span>
                    <label class="sr-only" for={`${prefixo}-responsavel-${indice}`}>
                        Responsável pela tarefa {indice + 1}
                    </label>
                    <select id={`${prefixo}-responsavel-${indice}`} class="sys-selecao"
                        bind:value={tarefa.userid}>
                        <option value={0}>Selecione o responsável…</option>
                        {#each usuarios as usuario (usuario.id)}
                            <option value={usuario.id}>{usuario.nome} · {usuario.email}</option>
                        {/each}
                    </select>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                        onclick={() => remover(indice)}>
                        Remover<span class="sr-only"> tarefa {indice + 1}</span>
                    </button>
                </li>
            {/each}
        </ol>
    {/if}

    {#if podeAdicionar}
        <div class="gs-tarefa">
            <label class="gs-tarefa-rotulo" for={`${prefixo}-nova-tarefa`}>Nova tarefa</label>
            <select id={`${prefixo}-nova-tarefa`} class="sys-selecao" bind:value={tipoNova}>
                <option value="analise">Análise</option>
                <option value="arquivamento">Arquivamento</option>
            </select>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={adicionar}
                disabled={tipoNova === 'arquivamento' && !temAnalise}>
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

<style>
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
    .gs-tarefa .sys-selecao {
        flex: 1 1 12rem;
        min-width: 10rem;
    }
</style>
