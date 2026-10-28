<script lang="ts">
    /**
     * Cadastrados das etapas Tipo de legenda e Legenda (§11).
     *
     * Mesmo desenho das demais listas: Editar (abre a etapa com o registro
     * carregado) e Excluir com confirmação. A exclusão do tipo é recusada pela
     * API quando já existe legenda usando-o. As etapas não têm CSV.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { EntidadeLegenda, RegistroLegenda } from './types';

    let {
        config,
        entidade,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        /** Etapa listada: o tipo de legenda ou a legenda. */
        entidade: EntidadeLegenda;
        versao?: number;
        aoEditar: (registro: RegistroLegenda) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<RegistroLegenda[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroLegenda | null>(null);

    let ehLegenda = $derived(entidade === 'legenda');

    /** Carrega os tipos de legenda ou as legendas da etapa ativa. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
            'legenda_listar', { entidade });
        carregando = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        void entidade;
        untrack(carregar);
    });

    /** Exclui o registro depois da confirmação; tipo em uso a API recusa. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_excluir',
            { entidade, id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(ehLegenda ? 'Legenda excluída.' : 'Tipo de legenda excluído.');
    }
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">{ehLegenda ? 'Nenhuma legenda cadastrada.' : 'Nenhum tipo de legenda cadastrado.'}</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label={`Cadastrados: ${ehLegenda ? 'Legenda' : 'Tipo de legenda'}`}>
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        {#if ehLegenda}
                            <th scope="col">Sigla</th>
                            <th scope="col">Tipo de legenda</th>
                        {/if}
                        <th scope="col">Descrição</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as registro (registro.id)}
                        <tr>
                            <td>{registro.name}</td>
                            <td>{registro.code}</td>
                            {#if ehLegenda}
                                <td>{registro.sigla || SEM_DATA}</td>
                                <td>{registro.tiponome || SEM_DATA}</td>
                            {/if}
                            <td>{registro.description || SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(registro)}>
                                    Editar<span class="sr-only"> {registro.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = registro)}>
                                    Excluir<span class="sr-only"> {registro.name}</span>
                                </button>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={ehLegenda ? 'Excluir legenda' : 'Excluir tipo de legenda'}
    mensagem={`Excluir "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.${ehLegenda ? '' : ' Tipos de legenda com legendas cadastradas não são excluídos.'}`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
