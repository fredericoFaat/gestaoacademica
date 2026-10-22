<script lang="ts">
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import DetalhesDrawer from './DetalhesDrawer.svelte';
    import type { Registro, TipoCadastro } from './types';

    let {
        config,
        tipo,
        aoEditar,
        aoErro,
        aoSucesso,
        somenteLeitura = false,
        versao = 0,
        aoDetalheMudar = undefined,
    }: {
        config: ConfigApp;
        tipo: TipoCadastro;
        aoEditar: (registro: Registro) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        somenteLeitura?: boolean;
        versao?: number;
        aoDetalheMudar?: (aberto: boolean) => void;
    } = $props();

    const rotulos: Record<TipoCadastro, string> = { grupo: 'Grupo', turma: 'Turma', subturma: 'Subturma' };

    let registros = $state<Registro[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Registro | null>(null);
    // Detalhe somente leitura (§12): o registro aberto e o gatilho para devolver o foco.
    let emDetalhe = $state<Registro | null>(null);
    let gatilhoDetalhe: HTMLElement | null = null;

    // Avisa o App quando o detalhe abre ou fecha: enquanto abre, o drawer esquerdo não bloqueia.
    // O cleanup cobre a saída de tela com o detalhe aberto (troca de aba, editar, fechar o
    // drawer): sem ele o flag detalheAberto ficaria preso em true (§12).
    $effect(() => {
        const aberto = emDetalhe !== null;
        aoDetalheMudar?.(aberto);
        return () => {
            if (aberto) {
                aoDetalheMudar?.(false);
            }
        };
    });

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

    /** Baixa os cadastros do tipo ativo como CSV, no mesmo formato da importação. */
    async function exportarCsv(): Promise<void> {
        const resposta = await operationApi<{ csv: string }>(config.apiUrl, config.sesskey, 'exportar', { tipo });
        if (!resposta.ok) {
            aoErro(resposta.error);
            return;
        }
        const blob = new Blob([resposta.csv], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${tipo}s.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }


    // Recarrega ao montar, ao trocar de tipo e sempre que 'versao' muda (salvar, editar ou excluir).
    $effect(() => {
        void tipo;
        void versao;
        carregar();
    });
</script>

<div aria-busy={carregando}>
    <div class="gs-barra">
        <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarCsv} disabled={carregando}>
            Exportar CSV
        </button>
    </div>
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
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as registro (registro.id)}
                        <tr>
                            <td><code title="Use Nome#id no CSV para desambiguar">{registro.id}</code></td>
                            <td>{registro.name}</td>
                            <td>{registro.code}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(registro)}>
                                    Editar<span class="sr-only"> {registro.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => { gatilhoDetalhe = e.currentTarget as HTMLElement; emDetalhe = registro; }}>
                                    Detalhes<span class="sr-only"> {registro.name}</span>
                                </button>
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

{#if emDetalhe}
    <DetalhesDrawer {config} {tipo} registro={emDetalhe}
        aoFechar={() => { emDetalhe = null; gatilhoDetalhe?.focus(); }} />
{/if}

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir cadastro"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

<style>
    .gs-barra {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 0.5rem;
    }
    .gs-acoes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
</style>
