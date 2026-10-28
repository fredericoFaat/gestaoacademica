<script lang="ts">
    /**
     * Cadastrados da etapa Modelo de informe (§11).
     *
     * Mesmo desenho das demais listas, com **Exportar CSV**: o modelo é o tipo de
     * fluxo (a fila do informe), a descrição e os campos do formulário. Editar abre
     * a etapa com o registro carregado; Excluir pede confirmação e a API recusa
     * modelo em uso.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { ModeloInforme } from './types';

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
        aoEditar: (modelo: ModeloInforme) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let modelos = $state<ModeloInforme[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModeloInforme | null>(null);

    /** Paginação da lista: 5 modelos por página, como o Boletim da Caixa. */
    const POR_PAGINA = 5;
    let pagina = $state(1);
    let totalPaginas = $derived(Math.max(1, Math.ceil(modelos.length / POR_PAGINA)));
    // A página guardada pode passar do total depois de excluir um modelo.
    let paginaAtual = $derived(Math.min(pagina, totalPaginas));
    let visiveis = $derived(modelos.slice((paginaAtual - 1) * POR_PAGINA, paginaAtual * POR_PAGINA));

    /** Carrega os modelos de informe com o tipo de fluxo e as áreas de texto. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modelos: ModeloInforme[] }>(config.apiUrl,
            config.sesskey, 'informe_modelo_texto_listar');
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
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modelo_texto_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modelo de informe excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe_modelo_texto" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modelos.length === 0}
        <p class="sys-vazio">Nenhum modelo de informe cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Modelo de informe">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Código</th>
                        <th scope="col">Tipo de fluxo</th>
                        <th scope="col">Campos do informe</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as modelo (modelo.id)}
                        <tr>
                            <td>{modelo.name}</td>
                            <td>{modelo.description || SEM_DATA}</td>
                            <td>{modelo.code}</td>
                            <td>{modelo.tiponome || SEM_DATA}</td>
                            <td>
                                {#if modelo.areas.length}
                                    {modelo.areas
                                        .map((area) => `${area.nome} (${(area.tipo ?? 'texto') === 'input' ? 'linha' : 'texto'})`)
                                        .join(' · ')}
                                {:else}
                                    <span class="sys-muted">Nenhum campo</span>
                                {/if}
                            </td>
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
        {#if totalPaginas > 1}
            <nav class="gs-paginacao" aria-label="Paginação dos modelos de informe">
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                    disabled={paginaAtual <= 1} onclick={() => (pagina = paginaAtual - 1)}>
                    Anterior
                </button>
                <span class="sys-muted" role="status">Página {paginaAtual} de {totalPaginas}</span>
                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                    disabled={paginaAtual >= totalPaginas} onclick={() => (pagina = paginaAtual + 1)}>
                    Próxima
                </button>
            </nav>
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modelo de informe"
    mensagem={`Excluir o modelo "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita. Modelos já usados por um informe não são excluídos.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

<style>
    /* Paginação da lista: Anterior e Próxima ladeando a página atual. */
    .gs-paginacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.6rem;
    }
</style>
