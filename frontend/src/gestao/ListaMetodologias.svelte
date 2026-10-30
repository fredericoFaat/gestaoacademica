<script lang="ts">
    /**
     * Cadastrados da etapa Nova metodologia didática (§16).
     *
     * Mesmo desenho das demais listas: Detalhes (somente leitura, com o passo a
     * passo renderizado), Editar (abre o formulário com o registro carregado) e
     * Excluir com confirmação. A metodologia não é citada por outro cadastro,
     * então a exclusão não tem cascata.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { Metodologia } from './types';

    let {
        config,
        versao = 0,
        aoDetalhar,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        /** Abre o detalhe somente leitura no App, que guarda o foco de retorno. */
        aoDetalhar: (registro: Metodologia, gatilho: HTMLElement) => void;
        aoEditar: (registro: Metodologia) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<Metodologia[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Metodologia | null>(null);

    /** Carrega as metodologias cadastradas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: Metodologia[] }>(config.apiUrl, config.sesskey,
            'metodologia_listar');
        carregando = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui o registro depois da confirmação. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'metodologia_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Metodologia didática excluída.');
    }
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhuma metodologia didática cadastrada.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Metodologia didática">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Nome</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as registro (registro.id)}
                        <tr>
                            <td>{registro.id}</td>
                            <td>{registro.name}</td>
                            <td>{registro.sigla || SEM_DATA}</td>
                            <td>{registro.code}</td>
                            <td>{registro.description || SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(evento) => aoDetalhar(registro, evento.currentTarget)}>
                                    Detalhes<span class="sr-only"> {registro.name}</span>
                                </button>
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
    titulo="Excluir metodologia didática"
    mensagem={`Excluir "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
