<script lang="ts">
    import { TableBodyRow } from 'flowbite-svelte';
    /**
     * Cadastrados da etapa Legenda (§11).
     *
     * Mesmo desenho das demais listas: Editar (abre a etapa com o registro
     * carregado) e Excluir com confirmação. A coluna Usos mostra onde a legenda
     * aparece: motivo de ausência da lista de presença e/ou fato observado do
     * diário de instrução. A paginação, a seleção em lote e a casca da tabela
     * vêm de `lib/ListaPaginada.svelte`.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaPaginada from '../lib/ListaPaginada.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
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
    // Filtros por coluna da tabela de legendas.
    let filtroId = $state('');
    let filtroArquivado = $state('');
    let filtroTitulo = $state('');
    let filtroDescricao = $state('');
    let filtroSigla = $state('');
    let filtroUsos = $state('');
    let filtrados = $derived(registros.filter((registro) => casaFiltro(String(registro.id), filtroId)
        && casaFiltro(textoArquivado(registro.arquivado), filtroArquivado)
        && casaFiltro(registro.title, filtroTitulo)
        && casaFiltro(registro.description ?? '', filtroDescricao)
        && casaFiltro(registro.sigla ?? '', filtroSigla)
        && casaFiltro(usos(registro), filtroUsos)));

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

<ListaPaginada
    {config}
    entidade="legenda"
    ariaLabel="Cadastrados: Legenda"
    rotulo="legendas"
    {carregando}
    total={registros.length}
    itens={filtrados}
    colspan={8}
    chave={versao}
    vazio="Nenhuma legenda cadastrada."
    bind:selecionados
    {aoErro}
    {aoSucesso}
>
    {#snippet cabecalho()}
        <tr>
            <th scope="col"><span class="sr-only">Seleção</span></th>
            <th scope="col">ID</th>
            <th scope="col">Título</th>
            <th scope="col">Descrição</th>
            <th scope="col">Sigla</th>
            <th scope="col">Usos</th>
            <th scope="col">Arquivado</th>
            <th scope="col"><span class="sys-muted">Ações</span></th>
        </tr>
        <tr class="gs-filtros">
            <th scope="col"><span class="sr-only">Filtros</span></th>
            <FiltroColuna rotulo="ID" bind:valor={filtroId} />
            <FiltroColuna rotulo="Título" bind:valor={filtroTitulo} />
            <FiltroColuna rotulo="Descrição" bind:valor={filtroDescricao} />
            <FiltroColuna rotulo="Sigla" bind:valor={filtroSigla} />
            <FiltroColuna rotulo="Usos" bind:valor={filtroUsos} />
            <FiltroColuna rotulo="Arquivado" bind:valor={filtroArquivado} />
            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
        </tr>
    {/snippet}

    {#snippet linha(registro)}
        <TableBodyRow>
            <td><SelecaoCaixa id={registro.id} rotulo={registro.title} bind:selecionados /></td>
            <td><code title="Use Nome#id no CSV para desambiguar">{registro.id}</code></td>
            <td>{registro.title}</td>
            <td>{registro.description || SEM_DATA}</td>
            <td>{registro.sigla || SEM_DATA}</td>
            <td>{usos(registro)}</td>
            <td>{textoArquivado(registro.arquivado)}</td>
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
        </TableBodyRow>
    {/snippet}
</ListaPaginada>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir legenda"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
