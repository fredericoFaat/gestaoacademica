<script lang="ts">
    /**
     * Cadastrados da etapa Modalidade de informe (§11).
     *
     * Mesmo desenho das demais listas, com **Exportar CSV**: a modalidade é o tipo de
     * fluxo (a fila do informe) e os campos do formulário. Editar abre
     * a etapa com o registro carregado; Excluir pede confirmação e a API recusa
     * modalidade em uso.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { ModalidadeInforme } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        /** Abre a etapa Modalidade com o registro carregado. */
        aoEditar: (modalidade: ModalidadeInforme) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let modalidades = $state<ModalidadeInforme[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ModalidadeInforme | null>(null);

    /** Paginação da lista: 5 modalidades por página, como o Boletim da Caixa. */
    const POR_PAGINA = 5;
    let pagina = $state(1);
    let totalPaginas = $derived(Math.max(1, Math.ceil(modalidades.length / POR_PAGINA)));
    // A página guardada pode passar do total depois de excluir uma modalidade.
    let paginaAtual = $derived(Math.min(pagina, totalPaginas));
    let visiveis = $derived(modalidades.slice((paginaAtual - 1) * POR_PAGINA, paginaAtual * POR_PAGINA));

    /** Carrega as modalidades de informe com a modalidade de fluxo e as áreas de texto. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ modalidades: ModalidadeInforme[] }>(config.apiUrl,
            config.sesskey, 'informe_modalidade_texto_listar');
        carregando = false;
        if (r.ok) {
            modalidades = r.modalidades;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui a modalidade depois da confirmação; em uso, a API recusa. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_texto_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Modalidade de informe excluída.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe_modalidade_texto" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">Nenhuma modalidade de informe cadastrada.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-tabela" aria-label="Cadastrados: Modalidade de informe">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Campos do informe</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as modalidade (modalidade.id)}
                        <tr>
                            <td>{modalidade.id}</td>
                            <td>{modalidade.title}</td>
                            <td>{modalidade.tiponome || SEM_DATA}</td>
                            <td>
                                {#if modalidade.areas.length}
                                    {modalidade.areas
                                        .map((area) => `${area.nome} (${(area.tipo ?? 'texto') === 'input' ? 'linha' : 'texto'})`)
                                        .join(' · ')}
                                {:else}
                                    <span class="sys-muted">Nenhum campo</span>
                                {/if}
                            </td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-xs"
                                    onclick={() => aoEditar(modalidade)}>
                                    Editar<span class="sr-only"> {modalidade.name}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = modalidade)}>
                                    Excluir<span class="sr-only"> {modalidade.name}</span>
                                </button>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
        {#if totalPaginas > 1}
            <nav class="gs-paginacao" aria-label="Paginação das modalidades de informe">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    disabled={paginaAtual <= 1} onclick={() => (pagina = paginaAtual - 1)}>
                    Anterior
                </button>
                <span class="sys-muted" role="status">Página {paginaAtual} de {totalPaginas}</span>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                    disabled={paginaAtual >= totalPaginas} onclick={() => (pagina = paginaAtual + 1)}>
                    Próxima
                </button>
            </nav>
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir modalidade de informe"
    mensagem={`Excluir a modalidade "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita. Modalidades já usados por um informe não são excluídos.`}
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
