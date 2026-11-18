<script lang="ts">
    /**
     * Check-list do registro (§11): informe e aviso.
     *
     * As duas modalidades usam o mesmo cadastro de modalidade de check-list e a mesma
     * coluna de snapshot, então o componente é um só. Os itens vêm do snapshot
     * copiado da modalidade no encaminhamento.
     *
     * - **Informe**: cada item tem uma marcação por participante — quem encaminhou
     *   e cada analista do fluxo (`marcas`). O usuário só altera a **própria**
     *   (`propria`) e o item fica feito quando todas estão marcadas. Quem
     *   encaminhou marca no modal "Atualizar check-list" da Caixa; o analista, na
     *   Análise.
     * - **Aviso**: marcação única, do responsável pela etapa de análise atual.
     *
     * A tela passa `podeMarcar`; o servidor confere quem marca (§15).
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from './api';
    import type { ConfigApp } from './mount';
    import type { ItemChecklistInforme } from './types';
    import SeloNovo from './SeloNovo.svelte';
    import { ehNovo, type VistoAnterior } from './novidades';

    let {
        config,
        enqueteid,
        itens = [],
        podeMarcar = false,
        tabela = false,
        vistoAnterior = null,
        mostrarPapel = true,
        aoErro,
        aoAtualizar,
    }: {
        /** O que o usuário já tinha visto: os itens alterados depois ganham o selo "Nova". */
        vistoAnterior?: VistoAnterior;
        /** Mostra o papel ao lado do nome (Analista, Acompanha, você); o Verificar esconde. */
        mostrarPapel?: boolean;
        config: ConfigApp;
        /** Id do registro no fluxo (informe Informe_ ou aviso Aviso_). */
        enqueteid: number;
        itens?: ItemChecklistInforme[];
        /** Libera a marcação do usuário da sessão; os demais veem o estado. */
        podeMarcar?: boolean;
        /** Desenha os itens numa tabela (diálogo "Ver informe" da Caixa e modal de análise do formulário, §11). */
        tabela?: boolean;
        /** Opcional: nas telas somente leitura o componente não grava nada. */
        aoErro?: (mensagem: string) => void;
        /** Chamado depois da gravação, com a check-list devolvida pelo servidor. */
        aoAtualizar?: (itens: ItemChecklistInforme[]) => void;
    } = $props();

    // Cópia local: a marcação responde na hora e o servidor confirma em seguida.
    let locais = $state<ItemChecklistInforme[]>([]);
    let gravando = $state(false);

    $effect(() => {
        locais = itens.map((item) => ({ ...item, marcas: (item.marcas ?? []).map((m) => ({ ...m })) }));
    });

    let cumpridos = $derived(locais.filter((item) => item.cumprido).length);

    /** Item feito: no informe, todas as marcações; no aviso, a marcação única. */
    function feito(item: ItemChecklistInforme): boolean {
        const marcas = item.marcas ?? [];
        return marcas.length > 0 ? marcas.every((m) => m.marcado) : item.cumprido;
    }

    /** Estado da marcação do usuário no item (o que vai para o servidor). */
    function proprioMarcado(item: ItemChecklistInforme): boolean {
        const marcas = item.marcas ?? [];
        if (marcas.length === 0) {
            return item.cumprido;
        }
        return marcas.find((m) => m.propria)?.marcado ?? false;
    }

    /** Inverte a marcação do usuário no item e grava a lista inteira. */
    async function alternar(item: ItemChecklistInforme): Promise<void> {
        if (!podeMarcar || gravando) {
            return;
        }
        const anterior = locais;
        locais = locais.map((atual) => {
            if (atual.ordem !== item.ordem) {
                return atual;
            }
            const marcas = atual.marcas ?? [];
            if (marcas.length === 0) {
                return { ...atual, cumprido: !atual.cumprido };
            }
            const novas = marcas.map((m) => (m.propria ? { ...m, marcado: !m.marcado } : m));
            return { ...atual, marcas: novas, cumprido: novas.every((m) => m.marcado) };
        });
        gravando = true;
        const r = await operationApi<{ checklist: ItemChecklistInforme[] }>(
            config.apiUrl, config.sesskey, 'checklist_atualizar', {
            id: enqueteid,
            itens: locais.map((atual) => ({ ordem: atual.ordem, marcado: proprioMarcado(atual) })),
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
        <p class="sys-muted">Este registro foi encaminhado sem check-list.</p>
    {:else if tabela}
        <!-- Tabela do kit (§6): Table/TableBodyRow listrada com .sys-tabela. -->
        <Table striped={true} border={false} class="sys-tabela gs-checklist-tabela" aria-label="Itens da check-list">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Item</th>
                    <th scope="col">Marcações</th>
                    <th scope="col">Feito</th>
                </tr>
            </thead>
            <tbody>
                {#each locais as item (item.ordem)}
                    {@const marcas = item.marcas ?? []}
                    <TableBodyRow>
                        <td>{item.ordem}</td>
                        <td class="gs-checklist-texto" class:gs-checklist-cumprido={feito(item)}>{item.texto}{#if ehNovo(item, vistoAnterior)} <SeloNovo />{/if}</td>
                        <td>
                            {#if marcas.length === 0}
                                <div class="gs-checklist-linha">
                                    <input class="sys-caixa-selecao" type="checkbox"
                                        id={`gs-checklist-${enqueteid}-${item.ordem}`}
                                        checked={item.cumprido} disabled={!podeMarcar || gravando}
                                        onchange={() => alternar(item)} />
                                    <label class="gs-checklist-marca" for={`gs-checklist-${enqueteid}-${item.ordem}`}>Marcar</label>
                                </div>
                            {:else}
                                <ul class="gs-checklist-marcas-tabela">
                                    {#each marcas as marca (marca.userid)}
                                        {@const idCampo = `gs-checklist-${enqueteid}-${item.ordem}-${marca.userid}`}
                                        <li class="gs-checklist-linha">
                                            <input class="sys-caixa-selecao" type="checkbox" id={idCampo}
                                                checked={marca.marcado}
                                                disabled={!podeMarcar || !marca.propria || gravando}
                                                onchange={() => alternar(item)} />
                                            <label for={idCampo} class="gs-checklist-marca">
                                                {marca.nome}
                                                {#if mostrarPapel}<span class="sys-muted">({marca.papel}{marca.propria ? ', você' : ''})</span>{/if}
                                            </label>
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </td>
                        <td>{feito(item) ? 'Sim' : 'Não'}</td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
        <p class="sys-muted gs-checklist-contagem" role="status">
            {cumpridos} de {locais.length} feito(s)
        </p>
    {:else}
        <ul class="gs-checklist-lista">
            {#each locais as item (item.ordem)}
                {@const marcas = item.marcas ?? []}
                <li class="gs-checklist-item">
                    {#if marcas.length === 0}
                        <div class="gs-checklist-linha">
                            <input class="sys-caixa-selecao" type="checkbox"
                                id={`gs-checklist-${enqueteid}-${item.ordem}`}
                                checked={item.cumprido} disabled={!podeMarcar || gravando}
                                onchange={() => alternar(item)} />
                            <label class="gs-checklist-texto" class:gs-checklist-cumprido={item.cumprido}
                                for={`gs-checklist-${enqueteid}-${item.ordem}`}>{item.texto}{#if ehNovo(item, vistoAnterior)} <SeloNovo />{/if}</label>
                        </div>
                    {:else}
                        <fieldset class="gs-checklist-grupo">
                            <legend class="gs-checklist-texto" class:gs-checklist-cumprido={feito(item)}>
                                {item.texto}
                                {#if feito(item)}<span class="sys-muted"> — feito</span>{/if}
                                {#if ehNovo(item, vistoAnterior)} <SeloNovo />{/if}
                            </legend>
                            <ul class="gs-checklist-marcas">
                                {#each marcas as marca (marca.userid)}
                                    {@const idCampo = `gs-checklist-${enqueteid}-${item.ordem}-${marca.userid}`}
                                    <li class="gs-checklist-linha">
                                        <input class="sys-caixa-selecao" type="checkbox" id={idCampo}
                                            checked={marca.marcado}
                                            disabled={!podeMarcar || !marca.propria || gravando}
                                            onchange={() => alternar(item)} />
                                        <label for={idCampo} class="gs-checklist-marca">
                                            {marca.nome}
                                            {#if mostrarPapel}<span class="sys-muted">({marca.papel}{marca.propria ? ', você' : ''})</span>{/if}
                                        </label>
                                    </li>
                                {/each}
                            </ul>
                        </fieldset>
                    {/if}
                </li>
            {/each}
        </ul>
        <p class="sys-muted gs-checklist-contagem" role="status">
            {cumpridos} de {locais.length} feito(s)
        </p>
    {/if}
</div>

<style>
    .gs-checklist {
        display: grid;
        gap: 0.35rem;
    }
    .gs-checklist-lista,
    .gs-checklist-marcas {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-checklist-lista {
        gap: 0.6rem;
    }
    .gs-checklist-marcas {
        padding-left: 1.25rem;
        gap: 0.25rem;
    }
    .gs-checklist-marcas-tabela {
        display: grid;
        gap: 0.25rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    /* A tabela é o componente do Flowbite: as classes chegam por `class`, então
       a regra mira o elemento renderizado com :global. */
    :global(.gs-checklist-tabela) {
        width: 100%;
    }
    :global(.gs-checklist-tabela td) {
        vertical-align: top;
    }
    .gs-checklist-linha {
        display: flex;
        gap: 0.5rem;
        align-items: flex-start;
    }
    .gs-checklist-grupo {
        margin: 0;
        padding: 0;
        border: 0;
        min-width: 0;
    }
    .gs-checklist-grupo legend {
        padding: 0;
        margin-bottom: 0.25rem;
        font-weight: 600;
    }
    .gs-checklist-texto {
        font-size: 0.9rem;
    }
    .gs-checklist-marca {
        font-size: 0.85rem;
    }
    /* Item feito fica riscado, como o nome do próprio controle. */
    .gs-checklist-cumprido {
        text-decoration: line-through;
        opacity: 0.6;
    }
    .gs-checklist-contagem {
        margin: 0;
    }
</style>
