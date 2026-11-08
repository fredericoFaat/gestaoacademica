<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { DadosDetalhe, Registro, TipoCadastro } from '../lib/types';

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
    // Relação do cadastro (§16): o grupo tem coortes, a turma tem grupos e a
    // subturma tem turmas — é o segundo campo da tela, ao lado dos usuários.
    const rotuloRelacao: Record<TipoCadastro, string> = {
        grupo: 'Coortes', turma: 'Grupos', subturma: 'Turmas',
    };
    const rotulosPlural: Record<TipoCadastro, string> = {
        grupo: 'grupos', turma: 'turmas', subturma: 'subturmas',
    };

    /** Relação do tipo ativo, já resolvida em rótulos pelo backend. */
    function relacoes(registro: Registro): string[] {
        if (tipo === 'grupo') return registro.coortes ?? [];
        if (tipo === 'turma') return registro.grupos ?? [];
        return registro.turmas ?? [];
    }

    /** Nomes da relação ou o marcador único de ausência (§6). */
    function lista(nomes: string[]): string {
        return nomes.length > 0 ? nomes.join(', ') : SEM_DATA;
    }

    let registros = $state<Registro[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<Registro | null>(null);
    // Seleção em lote (§16): grupo, turma e subturma excluem várias linhas de uma
    // vez, com confirmação e uma linha de auditoria para o lote.
    let selecionados = $state<number[]>([]);
    let confirmacaoLote = $state(false);
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(registros));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(registros, pagina));
    // “Selecionar todas” marca a página aberta, que é a lista visível.
    let todosSelecionados = $derived(
        visiveis.length > 0 && visiveis.every((registro) => selecionados.includes(registro.id)),
    );

    /** Marca/desmarca todas as linhas da página aberta. */
    function alternarTodas(): void {
        selecionados = todosSelecionados ? [] : visiveis.map((registro) => registro.id);
    }

    /** Marca/desmarca uma linha pelo id. */
    function alternar(id: number): void {
        selecionados = selecionados.includes(id)
            ? selecionados.filter((selecionado) => selecionado !== id)
            : [...selecionados, id];
    }

    /** Exclui as linhas marcadas em uma chamada, com uma linha de auditoria. */
    async function excluirSelecionados(): Promise<void> {
        confirmacaoLote = false;
        const ids = [...selecionados];
        if (ids.length === 0) return;
        const resposta = await operationApi<{ excluidos: number }>(config.apiUrl, config.sesskey,
            'excluir_lote', { tipo, ids });
        if (resposta.ok) {
            selecionados = [];
            aoSucesso(`${resposta.excluidos} registro(s) excluído(s).`);
        } else {
            aoErro(resposta.error);
        }
    }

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
        // Trocar de cadastro começa na primeira página daquela lista.
        pagina = 1;
        void versao;
        // A seleção é da lista visível: trocar de etapa ou salvar/excluir limpa a marcação.
        selecionados = [];
        carregar();
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={tipo} {aoErro} />
    {#if registros.length > 0}
        <div class="gs-barra gs-selecao-lote" role="group" aria-label={`Seleção de ${rotulosPlural[tipo]}`}>
            <label class="gs-selecao-todas">
                <input type="checkbox" checked={todosSelecionados} onchange={alternarTodas} />
                Selecionar todas
            </label>
            {#if selecionados.length > 0}
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={() => (confirmacaoLote = true)}>
                    Excluir selecionados ({selecionados.length})
                </button>
            {/if}
        </div>
    {/if}
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhum {rotulos[tipo].toLowerCase()} cadastrado.</p>
    {:else}
        <div class:gs-lista-tabela={tipo === 'grupo'} class:overflow-x-auto={tipo !== 'grupo'}>
            <Table hoverable={true} striped={true} border={false} class="sys-tabela gs-cadastrados-tabela"
                aria-label={`Cadastrados: ${rotulos[tipo]}`}>
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Usuários</th>
                        <th scope="col">{rotuloRelacao[tipo]}</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each visiveis as registro (registro.id)}
                        <TableBodyRow>
                            <td>
                                <input type="checkbox" checked={selecionados.includes(registro.id)}
                                    onchange={() => alternar(registro.id)}
                                    aria-label={`Selecionar ${registro.title}`} />
                            </td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{registro.id}</code></td>
                            <td>{registro.title}</td>
                            <td>{registro.description || SEM_DATA}</td>
                            <td>{lista(registro.usuarios ?? [])}</td>
                            <td>{lista(relacoes(registro))}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(registro)}>
                                    Editar<span class="sr-only"> {registro.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar({ tipo, registro }, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {registro.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = registro)}>
                                    Excluir<span class="sr-only"> {registro.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo={rotulosPlural[tipo]}
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmacaoLote}
    titulo="Excluir cadastros"
    mensagem={`Excluir ${selecionados.length} registro(s) selecionado(s)? Esta ação não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluirSelecionados}
    aoCancelar={() => (confirmacaoLote = false)}
/>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir cadastro"
    mensagem={paraExcluir ? `Excluir "${paraExcluir.name}"? Esta ação não pode ser desfeita.` : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>

<style>
    /* Barra da seleção em lote: a ação fica ao lado do “Selecionar todas”. */
    .gs-selecao-lote {
        align-items: center;
        gap: 0.6rem;
        margin: 0.6rem 0;
    }

    .gs-selecao-todas {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.9rem;
        cursor: pointer;
    }
</style>

