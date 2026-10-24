<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import type { EntidadeProjeto, ProjetoPedagogico, RegistroProjeto } from './types';

    let {
        config,
        entidade,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeProjeto;
        versao?: number;
        /** A etapa de destino pode diferir da entidade do registro (vínculos editam o projeto). */
        aoEditar: (registro: RegistroProjeto, etapa?: EntidadeProjeto) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroProjeto, gatilho: HTMLElement) => void;
    } = $props();

    let projetos = $state<ProjetoPedagogico[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ProjetoPedagogico | null>(null);
    let geracao = 0;

    /** Carrega os projetos com os nomes dos currículos e perfis de egresso. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ projetos: ProjetoPedagogico[] }>(
            config.apiUrl, config.sesskey, 'projeto_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            projetos = r.projetos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o projeto depois da confirmação; os cursos são limpos no serviço. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Projeto pedagógico excluído.');
        await carregar();
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if projetos.length === 0}
        <p class="sys-vazio">Nenhum projeto pedagógico cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Projeto pedagógico de curso">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Currículos</th>
                        <th scope="col">Perfis de egresso</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each projetos as projeto (projeto.id)}
                        <tr>
                            <td>{projeto.name}</td>
                            <td>{projeto.code}</td>
                            <td>{projeto.curriculos.length > 0 ? projeto.curriculos.join(', ') : '—'}</td>
                            <td>{projeto.perfis.length > 0 ? projeto.perfis.join(', ') : '—'}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(projeto, entidade === 'projeto_vinculo'
                                        ? 'projeto_vinculo' : 'projeto')}>
                                    Editar<span class="sr-only"> {projeto.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar(projeto, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {projeto.name}</span>
                                </button>
                                {#if entidade === 'projeto'}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = projeto)}>
                                        Excluir<span class="sr-only"> {projeto.name}</span>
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

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir projeto pedagógico"
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
