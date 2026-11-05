<script lang="ts">
    /**
     * Cadastrados da etapa Legenda (§11).
     *
     * Mesmo desenho das demais listas: Editar (abre a etapa com o registro
     * carregado) e Excluir com confirmação. A coluna Usos mostra onde a legenda
     * aparece: motivo de ausência da lista de presença e/ou fato observado do
     * diário de instrução.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import type { RegistroLegenda } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: RegistroLegenda) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<RegistroLegenda[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroLegenda | null>(null);
    // Seleção em lote (§16): a exclusão dos marcados vai em uma chamada e uma
    // linha de auditoria.
    let selecionados = $state<number[]>([]);

    /** Carrega as legendas cadastradas. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
            'legenda_listar');
        carregando = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui a legenda depois da confirmação. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_excluir',
            { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Legenda excluída.');
    }

    /** Usos marcados na legenda, na ordem em que aparecem nas telas. */
    function usos(registro: RegistroLegenda): string {
        const lista: string[] = [];
        if (registro.motivoausencia) {
            lista.push('Motivo de ausência');
        }
        if (registro.fatoobservado) {
            lista.push('Fato observado');
        }
        return lista.length > 0 ? lista.join(', ') : SEM_DATA;
    }
</script>

<div aria-busy={carregando}>
    <SelecaoLote {config} entidade="legenda" itens={registros} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhuma legenda cadastrada.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-tabela" aria-label="Cadastrados: Legenda">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Usos</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as registro (registro.id)}
                        <tr>
                            <td><SelecaoCaixa id={registro.id} rotulo={registro.title} bind:selecionados /></td>
                            <td>{registro.id}</td>
                            <td>{registro.title}</td>
                            <td>{registro.sigla || SEM_DATA}</td>
                            <td>{usos(registro)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(registro)}>
                                    Editar<span class="sr-only"> {registro.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = registro)}>
                                    Excluir<span class="sr-only"> {registro.title}</span>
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
    titulo="Excluir legenda"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
