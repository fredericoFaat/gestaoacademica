<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import type { Competencia, EntidadeCompetencia, Perfil, RegistroCompetencia, TipoCompetencia } from './types';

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

    let tipos = $state<TipoCompetencia[]>([]);
    let competencias = $state<Competencia[]>([]);
    let perfis = $state<Perfil[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroCompetencia | null>(null);
    let geracao = 0;

    /** Carrega as três listas; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ tipos: TipoCompetencia[]; competencias: Competencia[]; perfis: Perfil[] }>(
            config.apiUrl, config.sesskey, 'competencia_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
            competencias = r.competencias;
            perfis = r.perfis;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação; o tipo em uso é recusado pelo servidor. */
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
        aoSucesso(alvo.entidade === 'tipo'
            ? 'Tipo de competência excluído.'
            : alvo.entidade === 'perfil' ? 'Perfil excluído.' : 'Competência excluída.');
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
    {:else if entidade === 'tipo'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhum tipo de competência cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de competência">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.name}</td>
                                <td>{tipo.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = tipo)}>
                                        Excluir<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'perfil'}
        {#if perfis.length === 0}
            <p class="sys-vazio">Nenhum perfil cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Perfil">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Competências</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each perfis as perfil (perfil.id)}
                            <tr>
                                <td>{perfil.name}</td>
                                <td>{perfil.code}</td>
                                <td>{perfil.competencias.length > 0 ? perfil.competencias.join(', ') : '—'}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(perfil)}>
                                        Editar<span class="sr-only"> {perfil.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(perfil, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {perfil.name}</span>
                                    </button>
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
    {:else}
        {#if competencias.length === 0}
            <p class="sys-vazio">Nenhuma competência cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Competência">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Tipo</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each competencias as competencia (competencia.id)}
                            <tr>
                                <td>{competencia.name}</td>
                                <td>{competencia.code}</td>
                                <td>{competencia.tiponome || '—'}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(competencia)}>
                                        Editar<span class="sr-only"> {competencia.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(competencia, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {competencia.name}</span>
                                    </button>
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
    titulo={paraExcluir?.entidade === 'tipo'
        ? 'Excluir tipo de competência'
        : paraExcluir?.entidade === 'perfil' ? 'Excluir perfil' : 'Excluir competência'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
