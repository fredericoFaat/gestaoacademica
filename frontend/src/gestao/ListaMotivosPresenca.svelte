<script lang="ts">
    /**
     * Cadastrados da etapa **Motivo de ausência** da lista de presença.
     *
     * O motivo nasce das legendas marcadas como motivo de ausência, então não há
     * Editar:
     * nome, sigla e código são os da legenda. Excluir continua na lista e é
     * recusado quando o motivo já foi usado por uma presença.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type { DadosDetalhe, MotivoListaPresenca } from './types';

    let {
        config,
        versao = 0,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    let motivos = $state<MotivoListaPresenca[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<{ id: number; nome: string } | null>(null);

    /** Carrega os motivos de ausência cadastrados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ motivos?: MotivoListaPresenca[] }>(
            config.apiUrl, config.sesskey, 'lista_presenca_listar');
        carregando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        motivos = r.motivos ?? [];
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui depois da confirmação; motivo em uso volta como toast. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_excluir', {
            entidade: 'motivo',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Motivo de ausência excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="lista_presenca_motivo" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if motivos.length === 0}
        <p class="sys-vazio">Nenhum motivo de ausência cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Motivo de ausência">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Título</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each motivos as motivo (motivo.id)}
                        <tr>
                            <td>{motivo.id}</td>
                            <td>{motivo.sigla}</td>
                            <td>{motivo.code}</td>
                            <td class="gs-acoes">
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar({ listapresenca: 'motivo', registro: motivo }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {motivo.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = { id: motivo.id, nome: motivo.name })}>
                                    Excluir<span class="sr-only"> {motivo.name}</span>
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
    titulo="Excluir motivo de ausência"
    mensagem={`Excluir "${paraExcluir?.nome ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
