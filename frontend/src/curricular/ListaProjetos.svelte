<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import BotaoExportar from '../gestao/BotaoExportar.svelte';
    import type { ProjetoPedagogico, RegistroProjeto } from './types';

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
        aoEditar: (registro: RegistroProjeto) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroProjeto, gatilho: HTMLElement) => void;
    } = $props();

    let projetos = $state<ProjetoPedagogico[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<ProjetoPedagogico | null>(null);
    let geracao = 0;

    /** Carrega os projetos pedagógicos cadastrados. */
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

    /** Exclui o projeto depois da confirmação; os vínculos dos cursos saem no serviço. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Projeto pedagógico excluído.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="projeto" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if projetos.length === 0}
        <p class="sys-vazio">Nenhum projeto pedagógico cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Projeto pedagógico de curso">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Nome</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each projetos as projeto (projeto.id)}
                        <tr>
                            <td>{projeto.id}</td>
                            <td>{projeto.name}</td>
                            <td>{projeto.code}</td>
                            <td>{projeto.description || SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(projeto)}>
                                    Editar<span class="sr-only"> {projeto.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar(projeto, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {projeto.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = projeto)}>
                                    Excluir<span class="sr-only"> {projeto.name}</span>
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
    titulo="Excluir projeto pedagógico"
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? Os vínculos dos cursos que usam este projeto também são apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
