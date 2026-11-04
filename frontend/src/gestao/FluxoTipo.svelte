<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    import { rotuloTipoEtapa } from '../lib/fluxo';
    /**
     * Prévia do fluxo de uma **modalidade de fluxo** (AGENTS.md §13).
     *
     * É o desenho da **Enquete**, adotado como padrão do plugin: a fila do
     * tipo na ordem real — número, análise/arquivamento e o responsável —, em vez
     * de uma frase “Fluxo: a → b” em cada formulário. A edição da fila continua
     * no `FilaTarefas`; aqui é só leitura.
     */
    import type { TarefaEnquete } from '../lib/types';

    let {
        tarefas,
        rotulo = 'Fluxo da modalidade de fluxo',
        nomeUsuario,
        nota,
    }: {
        tarefas: TarefaEnquete[];
        /** Título acima da lista; inclua o nome do tipo quando ele existe. */
        rotulo?: string;
        /** Nome do responsável quando a tarefa não traz `usuario`. */
        nomeUsuario?: (userid: number) => string;
        /** Observação abaixo da lista (o que acontece com o registro). */
        nota?: string;
    } = $props();

    /** Nome do responsável pela tarefa, na ordem das fontes da tela. */
    function responsavel(tarefa: TarefaEnquete): string {
        if (tarefa.usuario) {
            return tarefa.usuario;
        }
        const nome = nomeUsuario?.(tarefa.userid) ?? '';
        return nome || 'responsável não informado';
    }
</script>

<section class="gs-fluxo" aria-label={rotulo}>
    <p class="sys-label">{rotulo}</p>
    <ol class="gs-tarefas-lista">
        {#each tarefas as tarefa, indice (indice)}
            <li class="gs-tarefa">
                <Selo tom="neutro">{indice + 1}</Selo>
                <span class="gs-tarefa-tipo">{rotuloTipoEtapa(tarefa.tipo)}</span>
                <span class="sys-muted">{responsavel(tarefa)}</span>
            </li>
        {/each}
    </ol>
    {#if nota}
        <p class="sys-muted">{nota}</p>
    {/if}
</section>

<style>
    /* Mesmo desenho da Enquete: caixa do kit com a fila numerada. */
    .gs-fluxo {
        display: grid;
        gap: 0.4rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }

    .gs-tarefas-lista {
        display: grid;
        gap: 0.3rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .gs-tarefa {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.85rem;
    }

    .gs-tarefa-tipo {
        font-weight: 650;
        color: var(--sys-texto);
    }
</style>
