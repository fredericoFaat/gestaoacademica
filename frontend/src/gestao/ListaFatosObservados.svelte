<script lang="ts">
    /**
     * Cadastrados da etapa **Fato observado** do diário de instrução.
     *
     * O fato nasce da legenda marcada como fato observado: o código continua o da
     * legenda e não muda. Título e sigla são editáveis (o mesmo registro vale para
     * o catálogo da etapa e para o snapshot dos diários), o detalhe é somente
     * leitura e a exclusão é confirmada — e recusada quando um diário já usa o fato.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { DiarioFato } from './types';

    let {
        config,
        versao = 0,
        aoErro,
        aoSucesso,
        aoDetalhar,
        aoAlterar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        /** Abre o detalhe somente leitura no App, devolvendo o foco ao botão. */
        aoDetalhar: (registro: DiarioFato, gatilho: HTMLElement) => void;
        /** Avisa a etapa que um fato mudou, para recarregar o multiselect dos estudantes. */
        aoAlterar: () => void;
    } = $props();

    let registros = $state<DiarioFato[]>([]);
    let carregando = $state(true);
    let emEdicao = $state<{ id: number; name: string; sigla: string; code: string } | null>(null);
    let erroEdicao = $state('');
    let salvando = $state(false);
    let paraExcluir = $state<{ id: number; nome: string } | null>(null);

    /** Carrega os fatos observados cadastrados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ fatos?: DiarioFato[] }>(
            config.apiUrl, config.sesskey, 'diario_fatos');
        carregando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        registros = r.fatos ?? [];
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Abre o modal de edição com os valores atuais do fato. */
    function editar(fato: DiarioFato): void {
        erroEdicao = '';
        emEdicao = { id: fato.id, name: fato.name, sigla: fato.sigla, code: fato.code };
    }

    /** Grava título e sigla depois da confirmação do modal. */
    async function confirmarEdicao(): Promise<void> {
        if (!emEdicao || salvando) return;
        const nome = emEdicao.name.trim();
        if (nome === '') {
            erroEdicao = 'Informe o título do fato observado.';
            return;
        }
        if (emEdicao.sigla.trim().length > 8) {
            erroEdicao = 'A sigla deve ter no máximo 8 caracteres.';
            return;
        }
        salvando = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_fato_editar', {
            id: emEdicao.id,
            name: nome,
            sigla: emEdicao.sigla.trim(),
        });
        salvando = false;
        if (!r.ok) {
            // Erro de formulário dentro do <dialog>: fica no próprio diálogo (§7).
            erroEdicao = r.error;
            return;
        }
        emEdicao = null;
        erroEdicao = '';
        aoSucesso('Fato observado atualizado.');
        aoAlterar();
        await carregar();
    }

    /** Exclui depois da confirmação; fato em uso por um diário volta como erro. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_fato_excluir', {
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Fato observado excluído.');
        aoAlterar();
        await carregar();
    }
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhum fato observado cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Fato observado">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Código</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as fato (fato.legendaid)}
                        <tr>
                            <td>{fato.id}</td>
                            <td>{fato.name}</td>
                            <td>{fato.sigla || SEM_DATA}</td>
                            <td><code>{fato.code}</code></td>
                            <td class="gs-acoes">
                                {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(fato, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {fato.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={() => editar(fato)}>
                                        Editar<span class="sr-only"> {fato.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = { id: fato.id, nome: fato.name })}>
                                        Excluir<span class="sr-only"> {fato.name}</span>
                                    </button>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>

<!-- Editar: o campo Título fica no próprio modal de confirmação da gravação (§6). -->
<DialogoConfirmacao
    aberto={emEdicao !== null}
    titulo="Editar fato observado"
    mensagem="Altere o título e a sigla do fato observado. A ação será registrada no histórico de auditoria."
    textoConfirmar={salvando ? 'Salvando…' : 'Salvar'}
    aoConfirmar={confirmarEdicao}
    aoCancelar={() => { emEdicao = null; erroEdicao = ''; }}
>
    {#snippet detalhe()}
        {#if emEdicao}
            <div class="gs-campos">
                <label class="sys-label" for="gs-fato-titulo">Título</label>
                <input id="gs-fato-titulo" class="sys-input" maxlength="255" bind:value={emEdicao.name} />
                <label class="sys-label" for="gs-fato-sigla">Sigla</label>
                <input id="gs-fato-sigla" class="sys-input" maxlength="8" bind:value={emEdicao.sigla} />
                <p class="sys-muted">Código: <code>{emEdicao.code || SEM_DATA}</code></p>
                {#if erroEdicao}
                    <div class="sys-alert sys-alert-error" role="alert">{erroEdicao}</div>
                {/if}
            </div>
        {/if}
    {/snippet}
</DialogoConfirmacao>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir fato observado"
    mensagem={`Excluir "${paraExcluir?.nome ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
