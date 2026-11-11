<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginar, totalPaginas } from '../lib/paginar';
    import type { ProjetoPedagogico, RegistroProjeto } from './types';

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
        aoEditar: (registro: RegistroProjeto) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroProjeto, gatilho: HTMLElement) => void;
    } = $props();

    let projetos = $state<ProjetoPedagogico[]>([]);

    /** Regra da nota em texto: modalidade (peso), na ordem do cadastro. */
    function resumoRegra(projeto: ProjetoPedagogico): string {
        if (!projeto.regranota?.length) return SEM_DATA;
        return projeto.regranota
            .map((item) => `${item.nome || `#${item.tipoid}`} (${item.peso})`)
            .join(' · ');
    }
    let carregando = $state(true);
    let paraExcluir = $state<ProjetoPedagogico | null>(null);
    // Seleção em lote (§16) da lista embutida no formulário.
    let selecionados = $state<number[]>([]);
    let geracao = 0;
    // Filtros por coluna da tabela de projetos pedagógicos.
    let filtro = $state({
        id: '', titulo: '', descricao: '', sigla: '', curriculo: '', perfil: '', frequencia: '', regranota: '',
        arquivado: '',
    });
    let filtrados = $derived(projetos.filter((projeto) =>
        casaFiltro(String(projeto.id), filtro.id)
        && casaFiltro(textoArquivado(projeto.arquivado), filtro.arquivado)
        && casaFiltro(projeto.title, filtro.titulo)
        && casaFiltro(projeto.description ?? '', filtro.descricao)
        && casaFiltro(projeto.sigla ?? '', filtro.sigla)
        && casaFiltro(projeto.curriculonome ?? '', filtro.curriculo)
        && casaFiltro(projeto.perfilnome ?? '', filtro.perfil)
        && casaFiltro(projeto.frequencia > 0 ? `${projeto.frequencia}%` : SEM_DATA, filtro.frequencia)
        && casaFiltro(resumoRegra(projeto), filtro.regranota)));
    // Cadastrados paginados de 5 em 5 (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(filtrados));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    let visiveis = $derived(paginar(filtrados, pagina));

    /** Carrega os projetos pedagógicos cadastrados. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ projetos: ProjetoPedagogico[] }>(
            config.apiUrl, config.sesskey, 'projeto_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            projetos = r.projetos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o projeto depois da confirmação; os vínculos dos cursos saem no serviço. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso('Projeto pedagógico excluído.');
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="projeto" {aoErro} />
    <SelecaoLote {config} entidade="projeto" itens={visiveis} bind:selecionados {aoErro} {aoSucesso} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if projetos.length === 0}
        <p class="sys-vazio">Nenhum projeto pedagógico cadastrado.</p>
    {:else}
        <div class="gs-lista-tabela">
            <Table hoverable={true} striped={true} border={false}
                class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Projeto pedagógico de curso">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">Seleção</span></th>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Sigla</th>
                        <th scope="col">Currículo</th>
                        <th scope="col">Perfil por competências</th>
                        <th scope="col">Regra de frequência</th>
                        <th scope="col">Regra da nota</th>
                        <th scope="col">Arquivado</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                    <tr class="gs-filtros">
                        <th scope="col"><span class="sr-only">Filtros</span></th>
                        <FiltroColuna rotulo="ID" bind:valor={filtro.id} />
                        <FiltroColuna rotulo="Título" bind:valor={filtro.titulo} />
                        <FiltroColuna rotulo="Descrição" bind:valor={filtro.descricao} />
                        <FiltroColuna rotulo="Sigla" bind:valor={filtro.sigla} />
                        <FiltroColuna rotulo="Currículo" bind:valor={filtro.curriculo} />
                        <FiltroColuna rotulo="Perfil por competências" bind:valor={filtro.perfil} />
                        <FiltroColuna rotulo="Regra de frequência" bind:valor={filtro.frequencia} />
                        <FiltroColuna rotulo="Regra da nota" bind:valor={filtro.regranota} />
                        <FiltroColuna rotulo="Arquivado" bind:valor={filtro.arquivado} />
                        <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#if visiveis.length === 0}
                        <tr>
                            <td colspan="11" class="sys-muted gs-filtro-vazio">
                                Nenhum projeto pedagógico encontrado com os filtros.
                            </td>
                        </tr>
                    {/if}
                    {#each visiveis as projeto (projeto.id)}
                        <TableBodyRow>
                            <td><SelecaoCaixa id={projeto.id} rotulo={projeto.title} bind:selecionados /></td>
                            <td><code title="Use Nome#id no CSV para desambiguar">{projeto.id}</code></td>
                            <td>{projeto.title}</td>
                            <td>{projeto.description || SEM_DATA}</td>
                            <td>{projeto.sigla || SEM_DATA}</td>
                            <td>{projeto.curriculonome || SEM_DATA}</td>
                            <td>{projeto.perfilnome || SEM_DATA}</td>
                            <td>{projeto.frequencia > 0 ? `${projeto.frequencia}%` : SEM_DATA}</td>
                            <td>{resumoRegra(projeto)}</td>
                            <td>{textoArquivado(projeto.arquivado)}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={() => aoEditar(projeto)}>
                                    Editar<span class="sr-only"> {projeto.name}</span>
                                </button>
                                {#if config.podeGerir === true}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(e) => aoDetalhar(projeto, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {projeto.name}</span>
                                </button>
                                {/if}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = projeto)}>
                                    Excluir<span class="sr-only"> {projeto.name}</span>
                                </button>
                            </td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
        <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="projetos pedagógicos"
            aoMudar={(nova) => (pagina = nova)} />
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir projeto pedagógico"
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? Os vínculos dos cursos que usam este projeto também são apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
