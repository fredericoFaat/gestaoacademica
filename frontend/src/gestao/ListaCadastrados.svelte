<script lang="ts">
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { DadosDetalhe, Registro, TipoCadastro } from './types';

    let {
        config,
        tipo,
        aoEditar,
        aoErro,
        aoSucesso,
        somenteLeitura = false,
        versao = 0,
        aoDetalhar,
    }: {
        config: ConfigApp;
        tipo: TipoCadastro;
        aoEditar: (registro: Registro) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        somenteLeitura?: boolean;
        versao?: number;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    const rotulos: Record<TipoCadastro, string> = { grupo: 'Grupo', turma: 'Turma', subturma: 'Subturma' };

    let registros = $state<Registro[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Registro | null>(null);

    // Geração da última busca: resposta de uma busca antiga não sobrescreve a mais recente.
    let geracao = 0;

    /** Recarrega a lista do tipo ativo. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const resposta = await operationApi<{ registros: Registro[] }>(config.apiUrl, config.sesskey, 'listar', { tipo });
        if (minha !== geracao) return;
        carregando = false;
        if (resposta.ok) {
            registros = resposta.registros;
        } else {
            aoErro(resposta.error);
        }
    }

    /** Exclui o registro escolhido e atualiza a lista. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const resposta = await operationApi(config.apiUrl, config.sesskey, 'excluir', { tipo, id: alvo.id });
        if (resposta.ok) {
            // A mudança sobe ao App, que incrementa 'versao' e dispara a recarga.
            aoSucesso(`${rotulos[tipo]} excluído.`);
        } else {
            aoErro(resposta.error);
        }
    }

    // Recarrega ao montar, ao trocar de tipo e sempre que 'versao' muda (salvar, editar ou excluir).
    $effect(() => {
        void tipo;
        void versao;
        carregar();
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={tipo} {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhum {rotulos[tipo].toLowerCase()} cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label={`Cadastrados: ${rotulos[tipo]}`}>
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Sigla</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as registro (registro.id)}
                        <tr>
                            <td><code title="Use Nome#id no CSV para desambiguar">{registro.id}</code></td>
                            <td>{registro.name}</td>
                            <td>{registro.code}</td>
                            <td>{registro.sigla || SEM_DATA}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(registro)}>
                                    Editar<span class="sr-only"> {registro.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar({ tipo, registro }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {registro.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = registro)}>
                                    Excluir<span class="sr-only"> {registro.name}</span>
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
    titulo="Excluir cadastro"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

