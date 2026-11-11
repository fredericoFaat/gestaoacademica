<script lang="ts">
    import { TableBodyRow } from 'flowbite-svelte';
    /**
     * Designações cadastradas (§13): a tabela do fim do formulário Novo do fluxo
     * de Designação, com Exportar CSV, exclusão em lote, Editar e Excluir
     * confirmado. A paginação, a seleção em lote e a casca da tabela vêm de
     * `lib/ListaPaginada.svelte`.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA, dataCurta } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaPaginada from '../lib/ListaPaginada.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import type { Docencia } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: Docencia) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<Docencia[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Docencia | null>(null);
    // Seleção em lote (§16) das designações.
    let selecionados = $state<number[]>([]);
    let geracao = 0;

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ registros: Docencia[] }>(config.apiUrl, config.sesskey,
            'docencia_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'docencia_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa a versão e dispara a recarga.
        aoSucesso('Designação excluída.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<BotaoExportar {config} entidade="docencia" {aoErro} />

<ListaPaginada
    {config}
    entidade="docencia"
    ariaLabel="Cadastrados: Designação"
    rotulo="designações"
    {carregando}
    total={registros.length}
    itens={registros}
    colspan={14}
    chave={versao}
    vazio="Nenhuma designação cadastrada."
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
            <th scope="col">Usuário</th>
            <th scope="col">Unidades didáticas</th>
            <th scope="col">Unidades em vigor</th>
            <th scope="col">Ocupações</th>
            <th scope="col">Setores</th>
            <th scope="col">Certificações</th>
            <th scope="col">Início</th>
            <th scope="col">Término</th>
            <th scope="col">Arquivado</th>
            <th scope="col"><span class="sys-muted">Ações</span></th>
        </tr>
    {/snippet}

    {#snippet linha(item)}
        <TableBodyRow>
            <td><SelecaoCaixa id={item.id} rotulo={item.title} bind:selecionados /></td>
            <td><code title="Use Nome#id no CSV para desambiguar">{item.id}</code></td>
            <td>{item.title}</td>
            <td>{item.description || SEM_DATA}</td>
            <td>{item.usuario}</td>
            <td>{item.unidades.length > 0 ? item.unidades.join(', ') : SEM_DATA}</td>
            <td>{item.unidadesemvigor ?? 0}</td>
            <td>
                {(item.ocupacoes ?? []).length > 0
                    ? (item.ocupacoes ?? []).join(', ')
                    : SEM_DATA}
            </td>
            <td>
                {(item.setores ?? []).length > 0
                    ? (item.setores ?? []).join(', ')
                    : SEM_DATA}
            </td>
            <td>
                {(item.certificacoes ?? []).length > 0
                    ? (item.certificacoes ?? []).join(', ')
                    : SEM_DATA}
            </td>
            <td>{item.datainicio > 0 ? dataCurta(item.datainicio) : SEM_DATA}</td>
            <td>{item.datafim > 0 ? dataCurta(item.datafim) : SEM_DATA}</td>
            <td>{textoArquivado(item.arquivado)}</td>
            <td class="gs-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={() => aoEditar(item)}>
                    Editar<span class="sr-only"> {item.title}</span>
                </button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                    onclick={() => (paraExcluir = item)}>
                    Excluir<span class="sr-only"> {item.title}</span>
                </button>
            </td>
        </TableBodyRow>
    {/snippet}
</ListaPaginada>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir designação"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
