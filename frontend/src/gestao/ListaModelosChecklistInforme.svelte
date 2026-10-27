<script lang="ts">
    /**
     * Cadastrados da etapa Modelo de check-list do informe (§11).
     *
     * Mesmo desenho das demais listas: exportação CSV da etapa, Editar (abre a
     * etapa do formulário com o registro carregado) e Excluir com confirmação. A
     * exclusão é recusada pela API quando o modelo já foi usado por um informe.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { ModeloChecklistInforme } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        /** Abre a etapa Modelo com o registro carregado. */
        aoEditar: (modelo: ModeloChecklistInforme) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let modelos = $state<ModeloChecklistInforme[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModeloChecklistInforme | null>(null);

    /** Carrega os modelos de check-list com os itens. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modelos: ModeloChecklistInforme[] }>(config.apiUrl,
            config.sesskey, 'informe_modelo_listar');
        carregando = false;
        if (r.ok) {
            modelos = r.modelos;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui o modelo depois da confirmação; em uso, a API recusa. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modelo_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modelo de check-list excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe_modelo" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modelos.length === 0}
        <p class="sys-vazio">Nenhum modelo de check-list cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Modelo de check-list">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Itens</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each modelos as modelo (modelo.id)}
                        <tr>
                            <td>{modelo.name}</td>
                            <td>{modelo.code}</td>
                            <td>{modelo.itens.map((item) => item.texto).join(' · ')}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(modelo)}>
                                    Editar<span class="sr-only"> {modelo.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = modelo)}>
                                    Excluir<span class="sr-only"> {modelo.name}</span>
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
    titulo="Excluir modelo de check-list"
    mensagem={`Excluir o modelo "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita. Modelos já usados por um informe não são excluídos.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
