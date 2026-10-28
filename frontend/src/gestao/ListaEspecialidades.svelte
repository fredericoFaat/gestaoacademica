<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type {
        DadosDetalhe,
        EntidadeEspecialidade,
        ItemCertificacao,
        ItemEspecialidade,
        ItemQuadro,
        RegistroEspecialidade,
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
        entidade: EntidadeEspecialidade;
        versao?: number;
        aoEditar: (registro: RegistroEspecialidade) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Rótulo da etapa, usado na mensagem de exclusão e no título do diálogo.
    const rotulos: Record<EntidadeEspecialidade, string> = {
        quadro: 'Quadro',
        especialidade: 'Especialidade',
        certificacao: 'Certificação',
    };

    let quadros = $state<ItemQuadro[]>([]);
    let especialidades = $state<ItemEspecialidade[]>([]);
    let certificacoes = $state<ItemCertificacao[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<{ id: number; name: string } | null>(null);
    let geracao = 0;

    /** Carrega quadros, especialidades e certificações; a etapa ativa escolhe a lista. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            quadros: ItemQuadro[];
            especialidades: ItemEspecialidade[];
            certificacoes: ItemCertificacao[];
        }>(
            config.apiUrl,
            config.sesskey,
            'especialidade_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            quadros = r.quadros;
            especialidades = r.especialidades;
            certificacoes = r.certificacoes;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o quadro ou a especialidade depois da confirmação. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'especialidade_excluir', {
            entidade,
            id: alvo.id,
        });
        if (r.ok) {
            // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
            // pelo $effect: chamar carregar() aqui repetiria a requisição.
            aoSucesso(rotulos[entidade] + ' excluído' + (entidade === 'especialidade' ? 'a.' : '.'));
        } else {
            aoErro(r.error);
        }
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
    {:else if entidade === 'certificacao'}
        {#if certificacoes.length === 0}
            <p class="sys-vazio">Nenhuma certificação cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Certificação">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Sigla</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each certificacoes as certificacao (certificacao.id)}
                            <tr>
                                <td>{certificacao.name}</td>
                                <td>{certificacao.code}</td>
                                <td>{certificacao.sigla || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar({ entidade: 'certificacao', item: certificacao })}>
                                        Editar<span class="sr-only"> {certificacao.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(
                                            { especialidade: 'certificacao', registro: certificacao },
                                            e.currentTarget as HTMLElement,
                                        )}>
                                        Detalhes<span class="sr-only"> {certificacao.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = { id: certificacao.id, name: certificacao.name })}>
                                        Excluir<span class="sr-only"> {certificacao.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'quadro'}
        {#if quadros.length === 0}
            <p class="sys-vazio">Nenhum quadro cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Quadro">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Sigla</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each quadros as quadro (quadro.id)}
                            <tr>
                                <td>{quadro.name}</td>
                                <td>{quadro.code}</td>
                                <td>{quadro.sigla || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar({ entidade: 'quadro', item: quadro })}>
                                        Editar<span class="sr-only"> {quadro.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(
                                            { especialidade: 'quadro', registro: quadro },
                                            e.currentTarget as HTMLElement,
                                        )}>
                                        Detalhes<span class="sr-only"> {quadro.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = { id: quadro.id, name: quadro.name })}>
                                        Excluir<span class="sr-only"> {quadro.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else}
        {#if especialidades.length === 0}
            <p class="sys-vazio">Nenhuma especialidade cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Especialidade">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Quadros</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each especialidades as especialidade (especialidade.id)}
                            <tr>
                                <td>{especialidade.name}</td>
                                <td>{especialidade.code}</td>
                                <td>{especialidade.sigla || SEM_DATA}</td>
                                <td>{especialidade.quadros.length ? especialidade.quadros.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar({ entidade: 'especialidade', item: especialidade })}>
                                        Editar<span class="sr-only"> {especialidade.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(
                                            { especialidade: 'especialidade', registro: especialidade },
                                            e.currentTarget as HTMLElement,
                                        )}>
                                        Detalhes<span class="sr-only"> {especialidade.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = { id: especialidade.id, name: especialidade.name })}>
                                        Excluir<span class="sr-only"> {especialidade.name}</span>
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
    titulo={entidade === 'quadro' ? 'Excluir quadro' : entidade === 'certificacao' ? 'Excluir certificação' : 'Excluir especialidade'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
