<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type { ContextoEmprego, EntidadeFuncao, FuncaoOperacional, RegistroFuncao } from './types';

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
        entidade: EntidadeFuncao;
        versao?: number;
        aoEditar: (registro: RegistroFuncao) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroFuncao, gatilho: HTMLElement) => void;
    } = $props();

    let funcoes = $state<FuncaoOperacional[]>([]);
    let contextos = $state<ContextoEmprego[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroFuncao | null>(null);
    let geracao = 0;

    /** Carrega as duas listas; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ funcoes: FuncaoOperacional[]; contextos: ContextoEmprego[] }>(
            config.apiUrl, config.sesskey, 'funcao_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            funcoes = r.funcoes;
            contextos = r.contextos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação; a função sai dos contextos. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'funcao_excluir', {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso(alvo.entidade === 'funcao' ? 'Função operacional excluída.' : 'Contexto de emprego excluído.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={entidade} {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'funcao'}
        {#if funcoes.length === 0}
            <p class="sys-vazio">Nenhuma função operacional cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Função operacional">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Especialidades</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each funcoes as funcao (funcao.id)}
                            <tr>
                                <td>{funcao.name}</td>
                                <td>{funcao.code}</td>
                                <td>{funcao.sigla || SEM_DATA}</td>
                                <td>{funcao.especialidades.length > 0 ? funcao.especialidades.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(funcao)}>
                                        Editar<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(funcao, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = funcao)}>
                                        Excluir<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else}
        {#if contextos.length === 0}
            <p class="sys-vazio">Nenhum contexto de emprego cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Contexto de emprego">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Funções operacionais</th>
                            <th scope="col">Competências</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each contextos as contexto (contexto.id)}
                            <tr>
                                <td>{contexto.name}</td>
                                <td>{contexto.code}</td>
                                <td>{contexto.sigla || SEM_DATA}</td>
                                <td>{contexto.funcoes.length > 0 ? contexto.funcoes.join(', ') : SEM_DATA}</td>
                                <td>{contexto.competencias.length > 0 ? contexto.competencias.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(contexto)}>
                                        Editar<span class="sr-only"> {contexto.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(contexto, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {contexto.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = contexto)}>
                                        Excluir<span class="sr-only"> {contexto.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={paraExcluir?.entidade === 'funcao' ? 'Excluir função operacional' : 'Excluir contexto de emprego'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
