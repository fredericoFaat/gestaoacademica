<script lang="ts">
    /**
     * Check-list do informe (§11).
     *
     * Os itens vêm do snapshot copiado do modelo no encaminhamento; quem marca é o
     * responsável pela etapa atual do fluxo (§15), então a tela passa `podeMarcar`.
     * O componente é o mesmo em todos os lugares: na Análise e no Arquivo ele
     * marca; na Caixa, no detalhe e no relatório, só mostra.
     */
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ItemChecklistInforme } from './types';

    let {
        config,
        informeid,
        itens = [],
        podeMarcar = false,
        aoErro,
        aoAtualizar,
    }: {
        config: ConfigApp;
        informeid: number;
        itens?: ItemChecklistInforme[];
        /** Só o responsável pela etapa atual marca; os demais veem o estado. */
        podeMarcar?: boolean;
        /** Opcional: nas telas somente leitura o componente não grava nada. */
        aoErro?: (mensagem: string) => void;
        /** Chamado depois da gravação, com a check-list devolvida pelo servidor. */
        aoAtualizar?: (itens: ItemChecklistInforme[]) => void;
    } = $props();

    // Cópia local: a marcação responde na hora e o servidor confirma em seguida.
    let locais = $state<ItemChecklistInforme[]>([]);
    let gravando = $state(false);

    $effect(() => {
        locais = itens.map((item) => ({ ...item }));
    });

    let cumpridos = $derived(locais.filter((item) => item.cumprido).length);

    /** Marca ou desmarca o item e grava a lista inteira, como o servidor espera. */
    async function alternar(item: ItemChecklistInforme): Promise<void> {
        if (!podeMarcar || gravando) {
            return;
        }
        const anterior = locais;
        locais = locais.map((atual) =>
            atual.ordem === item.ordem ? { ...atual, cumprido: !atual.cumprido } : atual);
        gravando = true;
        const r = await operationApi<{ checklist: ItemChecklistInforme[] }>(
            config.apiUrl, config.sesskey, 'informe_checklist_atualizar', {
            id: informeid,
            itens: locais.map((atual) => ({ ordem: atual.ordem, cumprido: atual.cumprido })),
        });
        gravando = false;
        if (!r.ok) {
            // Erro devolve o estado anterior: a tela não pode mentir sobre o gravado.
            locais = anterior;
            aoErro?.(r.error);
            return;
        }
        locais = r.checklist;
        aoAtualizar?.(r.checklist);
    }
</script>

<div class="gs-checklist" aria-busy={gravando}>
    {#if locais.length === 0}
        <p class="sys-muted">Este informe foi encaminhado sem check-list.</p>
    {:else}
        <ul class="gs-checklist-lista">
            {#each locais as item (item.ordem)}
                <li class="gs-checklist-item">
                    <input class="sys-checkbox" type="checkbox" id={`gs-checklist-${informeid}-${item.ordem}`}
                        checked={item.cumprido} disabled={!podeMarcar || gravando}
                        onchange={() => alternar(item)} />
                    <label class="gs-checklist-texto" class:gs-checklist-cumprido={item.cumprido}
                        for={`gs-checklist-${informeid}-${item.ordem}`}>{item.texto}</label>
                </li>
            {/each}
        </ul>
        <p class="sys-muted gs-checklist-contagem" role="status">
            {cumpridos} de {locais.length} cumprido(s)
        </p>
    {/if}
</div>

<style>
    .gs-checklist {
        display: grid;
        gap: 0.35rem;
    }
    .gs-checklist-lista {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-checklist-item {
        display: flex;
        gap: 0.5rem;
        align-items: flex-start;
    }
    .gs-checklist-texto {
        font-size: 0.9rem;
    }
    /* Item cumprido fica riscado, como o nome do próprio controle. */
    .gs-checklist-cumprido {
        text-decoration: line-through;
        opacity: 0.6;
    }
    .gs-checklist-contagem {
        margin: 0;
    }
</style>
