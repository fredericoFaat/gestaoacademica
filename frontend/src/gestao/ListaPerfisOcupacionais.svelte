<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { EntidadeEstrutura, PerfilOcupacional, RegistroPerfilOcupacional } from './types';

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
        aoEditar: (registro: RegistroPerfilOcupacional) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (entidade: EntidadeEstrutura, registro: PerfilOcupacional, gatilho: HTMLElement) => void;
    } = $props();

    let itens = $state<PerfilOcupacional[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<PerfilOcupacional | null>(null);
    let geracao = 0;

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ perfisocupacionais: PerfilOcupacional[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            itens = r.perfisocupacionais;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o perfil depois da confirmação (§8). */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_excluir', {
            entidade: 'perfil_ocupacional',
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Perfil ocupacional excluído.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="perfil_ocupacional" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if itens.length === 0}
        <p class="sys-vazio">Nenhum perfil ocupacional cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-tabela" aria-label="Cadastrados: Perfil ocupacional">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Ocupação</th>
                        <th scope="col">Competências</th>
                        <th scope="col">Certificações</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each itens as item (item.id)}
                        <tr>
                            <td>{item.id}</td>
                            <td>{item.title}</td>
                            <td>{item.sigla || SEM_DATA}</td>
                            <td>{item.ocupacaonome || SEM_DATA}</td>
                            <td>{item.competencias.length > 0 ? item.competencias.join(', ') : SEM_DATA}</td>
                            <td>{item.certificacoes.length > 0 ? item.certificacoes.join(', ') : SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-xs"
                                    onclick={() => aoEditar(item)}>
                                    Editar<span class="sr-only"> {item.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar('perfil_ocupacional', item, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {item.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = item)}>
                                    Excluir<span class="sr-only"> {item.name}</span>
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
    titulo="Excluir perfil ocupacional"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
