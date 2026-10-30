<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type {
        Competencia,
        EntidadeCompetencia,
        EntidadeCsv,
        FuncaoCognitiva,
        Perfil,
        RegistroCompetencia,
    } from './types';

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
        entidade: EntidadeCompetencia;
        versao?: number;
        aoEditar: (registro: RegistroCompetencia) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroCompetencia, gatilho: HTMLElement) => void;
    } = $props();

    // As etapas têm o mesmo nome da entidade CSV.
    const CSV: Record<EntidadeCompetencia, EntidadeCsv> = {
        competencia: 'competencia',
        perfil: 'perfil',
        funcao_cognitiva: 'funcao_cognitiva',
    };

    let competencias = $state<Competencia[]>([]);
    let perfis = $state<Perfil[]>([]);
    let funcoescognitivas = $state<FuncaoCognitiva[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroCompetencia | null>(null);
    let geracao = 0;

    /** Carrega as listas; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            competencias: Competencia[];
            perfis: Perfil[];
            funcoescognitivas: FuncaoCognitiva[];
        }>(config.apiUrl, config.sesskey, 'competencia_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            competencias = r.competencias;
            perfis = r.perfis;
            funcoescognitivas = r.funcoescognitivas;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const acao = alvo.entidade === 'perfil' ? 'perfil_excluir' : 'competencia_excluir';
        const r = await operationApi(config.apiUrl, config.sesskey, acao, {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(alvo.entidade === 'perfil' ? 'Perfil excluído.'
            : alvo.entidade === 'funcao_cognitiva' ? 'Função cognitiva excluída.'
                : 'Competência excluída.');
        await carregar();
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={CSV[entidade]} {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'perfil'}
        {#if perfis.length === 0}
            <p class="sys-vazio">Nenhum perfil cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Perfil">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Competências</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each perfis as perfil (perfil.id)}
                            <tr>
                                <td>{perfil.id}</td>
                                <td>{perfil.code}</td>
                                <td>{perfil.description || SEM_DATA}</td>
                                <td>{perfil.competencias.length > 0 ? perfil.competencias.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(perfil)}>
                                        Editar<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(perfil, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = perfil)}>
                                        Excluir<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'funcao_cognitiva'}
        {#if funcoescognitivas.length === 0}
            <p class="sys-vazio">Nenhuma função cognitiva cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Função cognitiva">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Título</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each funcoescognitivas as funcao (funcao.id)}
                            <tr>
                                <td>{funcao.id}</td>
                                <td>{funcao.sigla || SEM_DATA}</td>
                                <td>{funcao.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(funcao)}>
                                        Editar<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(funcao, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {funcao.name}</span>
                                    </button>
                                    {/if}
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
        {#if competencias.length === 0}
            <p class="sys-vazio">Nenhuma competência cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Competência">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Sigla</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each competencias as competencia (competencia.id)}
                            <tr>
                                <td>{competencia.id}</td>
                                <td>{competencia.code}</td>
                                <td>{competencia.sigla || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(competencia)}>
                                        Editar<span class="sr-only"> {competencia.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(competencia, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {competencia.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = competencia)}>
                                        Excluir<span class="sr-only"> {competencia.name}</span>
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
    titulo={paraExcluir?.entidade === 'perfil' ? 'Excluir perfil'
        : paraExcluir?.entidade === 'funcao_cognitiva' ? 'Excluir função cognitiva'
            : 'Excluir competência'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
