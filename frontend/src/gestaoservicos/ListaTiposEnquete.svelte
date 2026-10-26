<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { DadosDetalhe } from './types';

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

    let tipos = $state<{ id: number; name: string; code: string }[]>([]);
    let carregando = $state(true);
    // Exclusão só depois da confirmação; o registro guardado também nomeia o diálogo.
    let paraExcluir = $state<{ id: number; name: string } | null>(null);

    /** Carrega os tipos de enquete. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ tipos: { id: number; name: string; code: string }[] }>(
            config.apiUrl, config.sesskey, 'enquete_listar',
        );
        carregando = false;
        // Falha de leitura também avisa: sem o toast a lista parecia vazia.
        if (r.ok) {
            tipos = r.tipos;
        } else {
            aoErro(r.error);
        }
    }

    // Carrega ao montar e de novo quando 'versao' muda. O efeito só lê 'versao'.
    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui depois da confirmação; erro (tipo em uso) volta como toast. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_excluir', { entidade: 'tipo', id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Tipo de enquete excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="tipo" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">Nenhum tipo de enquete cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Tipo de enquete">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each tipos as t (t.id)}
                        <tr>
                            <td>{t.name}</td>
                            <td>{t.code}</td>
                            <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(t.id)}>
                                        Editar<span class="sr-only"> {t.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar({ enquete: 'tipo', registro: t }, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {t.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = t)}>
                                        Excluir<span class="sr-only"> {t.name}</span>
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
    titulo="Excluir tipo de enquete"
    mensagem={`Excluir o tipo "${paraExcluir?.name ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
