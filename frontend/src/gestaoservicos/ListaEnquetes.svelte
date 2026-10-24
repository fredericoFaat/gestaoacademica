<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { DadosDetalhe } from './types';

    type Linha = { id: number; name: string; code: string; datainicio: number; datafim: number; anonima: number };

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (id: number) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    let enquetes = $state<Linha[]>([]);
    let carregando = $state(true);
    // Exclusão só depois da confirmação; o registro guardado também nomeia o diálogo.
    let paraExcluir = $state<Linha | null>(null);

    /** Formata um timestamp como dd/mm/aaaa para a tabela. */
    function data(ts: number): string {
        if (!ts) return '—';
        return new Date(ts * 1000).toLocaleDateString('pt-BR');
    }

    /** Carrega as enquetes encaminhadas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ enquetes: Linha[] }>(config.apiUrl, config.sesskey, 'enquete_listar');
        carregando = false;
        if (r.ok) enquetes = r.enquetes;
    }

    // Carrega ao montar e de novo quando 'versao' muda. O efeito só lê 'versao'.
    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui depois da confirmação; remove caixas, movimentos e respostas junto. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_excluir', { entidade: 'enquete', id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Enquete excluída.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="enquete" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if enquetes.length === 0}
        <p class="sys-vazio">Nenhuma enquete encaminhada.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Enquete">
                <thead>
                    <tr>
                        <th scope="col">Título</th>
                        <th scope="col">Código</th>
                        <th scope="col">Abertura</th>
                        <th scope="col">Encerramento</th>
                        <th scope="col">Anônima</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each enquetes as e (e.id)}
                        <tr>
                            <td>{e.name}</td>
                            <td>{e.code}</td>
                            <td>{data(e.datainicio)}</td>
                            <td>{data(e.datafim)}</td>
                            <td>{e.anonima ? 'Sim' : 'Não'}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(e.id)}>
                                    Editar<span class="sr-only"> {e.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(evento) => aoDetalhar({ enquete: 'enquete', registro: e }, evento.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {e.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = e)}>
                                    Excluir<span class="sr-only"> {e.name}</span>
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
    titulo="Excluir enquete"
    mensagem={`Excluir a enquete "${paraExcluir?.name ?? ''}"? As caixas, os movimentos e as respostas ligados a ela serão apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
