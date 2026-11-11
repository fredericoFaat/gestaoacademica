<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import FiltroColuna from '../lib/FiltroColuna.svelte';
    import { casaFiltro } from '../lib/filtros';
    import { paginaEfetiva, paginar, totalPaginas } from '../lib/paginar';
    import { CSV_CURRICULO } from './types';
    import type {
        AvaliacaoCurriculo,
        CampoCurricular,
        Curriculo,
        EntidadeCurriculo,
        RegistroCurriculo,
        TipoAvaliacaoCurriculo,
        TipoModuloCurriculo,
        TipoPeriodoCurriculo,
        VinculoCurriculo,
    } from './types';
    import { SEM_DATA, dataCurta as data } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';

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
        entidade: EntidadeCurriculo;
        versao?: number;
        /** A etapa de destino pode diferir da entidade do registro (pré-requisito edita o currículo). */
        aoEditar: (registro: RegistroCurriculo, etapa?: EntidadeCurriculo) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroCurriculo, gatilho: HTMLElement) => void;
    } = $props();

    let modulos = $state<TipoModuloCurriculo[]>([]);
    let periodos = $state<TipoPeriodoCurriculo[]>([]);
    let campos = $state<CampoCurricular[]>([]);
    let curriculos = $state<Curriculo[]>([]);
    let vinculos = $state<VinculoCurriculo[]>([]);
    let avaliacoes = $state<AvaliacaoCurriculo[]>([]);
    let avaliacaotipos = $state<TipoAvaliacaoCurriculo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroCurriculo | null>(null);
    // Seleção em lote (§16): as etapas com tabela própria, na chave do serviço de
    // exclusão, e o pré-requisito (a linha é o vínculo e o lote esvazia a lista dele).
    const LOTE: EntidadeCurriculo[] = ['modulo', 'periodo', 'campo_curricular', 'curriculo',
        'avaliacao_tipo', 'avaliacao', 'prerequisito'];
    let selecionados = $state<number[]>([]);
    // Filtros por coluna de cada tabela de cadastrados (a etapa aberta escolhe a lista).
    let filtroModulo = $state({ arquivado: '', id: '', titulo: '', descricao: '' });
    let filtroPeriodo = $state({ arquivado: '', id: '', titulo: '', descricao: '' });
    let filtroCampo = $state({ arquivado: '', id: '', titulo: '', descricao: '' });
    let filtroCurriculo = $state({ arquivado: '', id: '', titulo: '', descricao: '', datainicio: '' });
    let filtroPrerequisito = $state({ id: '', curriculo: '', unidade: '', prerequisitos: '' });
    let filtroAvaliacaoTipo = $state({ arquivado: '', id: '', titulo: '', descricao: '' });
    let modulosFiltrados = $derived(modulos.filter((modulo) => casaFiltro(String(modulo.id), filtroModulo.id)
        && casaFiltro(textoArquivado(modulo.arquivado), filtroModulo.arquivado)
        && casaFiltro(modulo.title, filtroModulo.titulo)
        && casaFiltro(modulo.description ?? '', filtroModulo.descricao)));
    let periodosFiltrados = $derived(periodos.filter((periodo) => casaFiltro(String(periodo.id), filtroPeriodo.id)
        && casaFiltro(textoArquivado(periodo.arquivado), filtroPeriodo.arquivado)
        && casaFiltro(periodo.title, filtroPeriodo.titulo)
        && casaFiltro(periodo.description ?? '', filtroPeriodo.descricao)));
    let camposFiltrados = $derived(campos.filter((campo) => casaFiltro(String(campo.id), filtroCampo.id)
        && casaFiltro(textoArquivado(campo.arquivado), filtroCampo.arquivado)
        && casaFiltro(campo.title, filtroCampo.titulo)
        && casaFiltro(campo.description ?? '', filtroCampo.descricao)));
    let curriculosFiltrados = $derived(curriculos.filter((curriculo) => casaFiltro(String(curriculo.id), filtroCurriculo.id)
        && casaFiltro(textoArquivado(curriculo.arquivado), filtroCurriculo.arquivado)
        && casaFiltro(curriculo.title, filtroCurriculo.titulo)
        && casaFiltro(curriculo.description ?? '', filtroCurriculo.descricao)
        && casaFiltro(data(curriculo.datainicio), filtroCurriculo.datainicio)));
    let vinculosPrerequisitoFiltrados = $derived(vinculos.filter((vinculo) =>
        casaFiltro(String(vinculo.id), filtroPrerequisito.id)
        && casaFiltro(vinculo.curriculonome ?? '', filtroPrerequisito.curriculo)
        && casaFiltro(vinculo.unidadecurricularnome ?? '', filtroPrerequisito.unidade)
        && casaFiltro(vinculo.prerequisitos.join(', '), filtroPrerequisito.prerequisitos)));
    let avaliacaotiposFiltrados = $derived(avaliacaotipos.filter((tipo) => casaFiltro(String(tipo.id), filtroAvaliacaoTipo.id)
        && casaFiltro(textoArquivado(tipo.arquivado), filtroAvaliacaoTipo.arquivado)
        && casaFiltro(tipo.title, filtroAvaliacaoTipo.titulo)
        && casaFiltro(tipo.description ?? '', filtroAvaliacaoTipo.descricao)));
    let itensLote = $derived(entidade === 'modulo' ? modulosFiltrados
        : entidade === 'periodo' ? periodosFiltrados
            : entidade === 'campo_curricular' ? camposFiltrados
            : entidade === 'curriculo' ? curriculosFiltrados
                : entidade === 'avaliacao_tipo' ? avaliacaotiposFiltrados
                    // Só os vínculos que têm pré-requisitos: excluir os demais não faria nada.
                    : entidade === 'prerequisito'
                        ? vinculosPrerequisitoFiltrados.filter((vinculo) => vinculo.prerequisitos.length > 0)
                        : avaliacoes);
    // Cadastrados paginados de 5 em 5, na lista da etapa aberta (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(itensLote));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    // O tipo explícito é a união das etapas: sem ele o TS fixa a primeira lista.
    let itensLotePagina = $derived(paginar<RegistroCurriculo>(itensLote, pagina));
    let modulosPagina = $derived(paginar(modulosFiltrados, pagina));
    let periodosPagina = $derived(paginar(periodosFiltrados, pagina));
    let camposPagina = $derived(paginar(camposFiltrados, pagina));
    let curriculosPagina = $derived(paginar(curriculosFiltrados, pagina));
    let vinculosPagina = $derived(paginar(vinculos, pagina));
    let vinculosPrerequisitoPagina = $derived(paginar(vinculosPrerequisitoFiltrados, pagina));
    let avaliacoesPagina = $derived(paginar(avaliacoes, pagina));
    let avaliacaotiposPagina = $derived(paginar(avaliacaotiposFiltrados, pagina));
    // O total é de cada tabela: o pré-requisito lista os vínculos, não só os que
    // já têm pré-requisitos (que é o recorte da seleção em lote).
    let paginasModulos = $derived(totalPaginas(modulosFiltrados));
    let paginasPeriodos = $derived(totalPaginas(periodosFiltrados));
    let paginasCampos = $derived(totalPaginas(camposFiltrados));
    let paginasCurriculos = $derived(totalPaginas(curriculosFiltrados));
    let paginasVinculos = $derived(totalPaginas(vinculos));
    let paginasPrerequisitos = $derived(totalPaginas(vinculosPrerequisitoFiltrados));
    let paginasAvaliacaoTipos = $derived(totalPaginas(avaliacaotiposFiltrados));
    let paginasAvaliacoes = $derived(totalPaginas(avaliacoes));
    // A seleção é da lista visível: trocar de etapa limpa a marcação, porque os ids
    // marcados são de outra tabela.
    let etapaAnterior = '';

    $effect(() => {
        if (etapaAnterior === entidade) return;
        etapaAnterior = entidade;
        selecionados = [];
        // Trocar de etapa começa na primeira página daquela lista.
        pagina = 1;
    });
    // O pré-requisito não é um cadastro próprio: excluir esvazia a lista do vínculo.
    let prerequisitoExcluir = $state<VinculoCurriculo | null>(null);
    let geracao = 0;
    // O vínculo não tem nome próprio: a etiqueta vem da unidade didática.
    let rotuloExclusao = $derived(
        paraExcluir === null ? ''
            : paraExcluir.entidade === 'vinculo' ? paraExcluir.unidadecurricularnome : paraExcluir.name,
    );

    const TITULO_EXCLUSAO: Record<string, string> = {
        modulo: 'Excluir módulo',
        periodo: 'Excluir período',
        campo_curricular: 'Excluir campo curricular',
        curriculo: 'Excluir currículo',
        vinculo: 'Excluir vínculo',
        avaliacao_tipo: 'Excluir modalidade de avaliação',
        avaliacao: 'Excluir avaliação da aprendizagem',
    };
    const MENSAGEM_EXCLUSAO: Record<string, string> = {
        modulo: 'Módulo excluído.',
        periodo: 'Período excluído.',
        campo_curricular: 'Campo curricular excluído.',
        curriculo: 'Currículo excluído.',
        vinculo: 'Vínculo excluído.',
        avaliacao_tipo: 'Modalidade de avaliação excluída.',
        avaliacao: 'Avaliação da aprendizagem excluída.',
    };

    /** Carrega as listas do currículo; a etapa ativa escolhe qual tabela aparece. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            modulos: TipoModuloCurriculo[];
            periodos: TipoPeriodoCurriculo[];
            campos: CampoCurricular[];
            curriculos: Curriculo[];
            vinculos: VinculoCurriculo[];
            avaliacoes: AvaliacaoCurriculo[];
            avaliacaotipos: TipoAvaliacaoCurriculo[];
        }>(config.apiUrl, config.sesskey, 'curriculo_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            modulos = r.modulos;
            periodos = r.periodos;
            campos = r.campos;
            curriculos = r.curriculos;
            vinculos = r.vinculos;
            avaliacoes = r.avaliacoes;
            avaliacaotipos = r.avaliacaotipos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação; as referências são limpas no serviço. */
    async function excluir(): Promise<void> {
        const vinculo = prerequisitoExcluir;
        const alvo = paraExcluir;
        paraExcluir = null;
        prerequisitoExcluir = null;
        if (vinculo) {
            // A mesma gravação da etapa: a lista vazia limpa os pré-requisitos do vínculo.
            const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_prerequisitos_salvar', {
                vinculoid: vinculo.id,
                prerequisitoids: [],
            });
            if (!r.ok) {
                aoErro(r.error);
                return;
            }
            aoSucesso('Pré-requisitos excluídos.');
            return;
        }
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'curriculo_excluir', {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso(MENSAGEM_EXCLUSAO[alvo.entidade]);
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={CSV_CURRICULO[entidade]} {aoErro} />
    {#if LOTE.includes(entidade)}
        <!-- O vínculo segue com Editar/Excluir individuais: a linha é o par currículo +
             unidade didática, não um cadastro próprio. -->
        <SelecaoLote {config} {entidade} itens={itensLotePagina} bind:selecionados {aoErro} {aoSucesso} />
    {/if}
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'modulo'}
        {#if modulos.length === 0}
            <p class="sys-vazio">Nenhum módulo cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Módulo">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroModulo.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroModulo.titulo} />
                            <FiltroColuna rotulo="Descrição" bind:valor={filtroModulo.descricao} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroModulo.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if modulosPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhum módulo encontrado com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each modulosPagina as modulo (modulo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={modulo.id} rotulo={modulo.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{modulo.id}</code></td>
                                <td>{modulo.title}</td>
                                <td>{modulo.description || SEM_DATA}</td>
                                <td>{textoArquivado(modulo.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(modulo)}>
                                        Editar<span class="sr-only"> {modulo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(modulo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {modulo.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = modulo)}>
                                        Excluir<span class="sr-only"> {modulo.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasModulos)} paginas={paginasModulos}
                rotulo="módulos do currículo" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'periodo'}
        {#if periodos.length === 0}
            <p class="sys-vazio">Nenhum tipo de período cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Período">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroPeriodo.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroPeriodo.titulo} />
                            <FiltroColuna rotulo="Descrição" bind:valor={filtroPeriodo.descricao} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroPeriodo.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if periodosPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhum período encontrado com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each periodosPagina as periodo (periodo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={periodo.id} rotulo={periodo.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{periodo.id}</code></td>
                                <td>{periodo.title}</td>
                                <td>{periodo.description || SEM_DATA}</td>
                                <td>{textoArquivado(periodo.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(periodo)}>
                                        Editar<span class="sr-only"> {periodo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(periodo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {periodo.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = periodo)}>
                                        Excluir<span class="sr-only"> {periodo.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasPeriodos)} paginas={paginasPeriodos}
                rotulo="períodos do currículo" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'campo_curricular'}
        {#if campos.length === 0}
            <p class="sys-vazio">Nenhum campo curricular cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Campo curricular">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroCampo.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroCampo.titulo} />
                            <FiltroColuna rotulo="Descrição" bind:valor={filtroCampo.descricao} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroCampo.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if camposPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhum campo curricular encontrado com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each camposPagina as campo (campo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={campo.id} rotulo={campo.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{campo.id}</code></td>
                                <td>{campo.title}</td>
                                <td>{campo.description || SEM_DATA}</td>
                                <td>{textoArquivado(campo.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(campo)}>
                                        Editar<span class="sr-only"> {campo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(campo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {campo.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = campo)}>
                                        Excluir<span class="sr-only"> {campo.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasCampos)} paginas={paginasCampos}
                rotulo="campos curriculares" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'curriculo'}
        {#if curriculos.length === 0}
            <p class="sys-vazio">Nenhum currículo cadastrado.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Currículo">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Data de início</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroCurriculo.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroCurriculo.titulo} />
                            <FiltroColuna rotulo="Descrição" bind:valor={filtroCurriculo.descricao} />
                            <FiltroColuna rotulo="Data de início" bind:valor={filtroCurriculo.datainicio} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroCurriculo.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if curriculosPagina.length === 0}
                            <tr>
                                <td colspan="7" class="sys-muted gs-filtro-vazio">
                                    Nenhum currículo encontrado com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each curriculosPagina as curriculo (curriculo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={curriculo.id} rotulo={curriculo.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{curriculo.id}</code></td>
                                <td>{curriculo.title}</td>
                                <td>{curriculo.description || SEM_DATA}</td>
                                <td>{data(curriculo.datainicio)}</td>
                                <td>{textoArquivado(curriculo.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(curriculo)}>
                                        Editar<span class="sr-only"> {curriculo.title}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(curriculo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {curriculo.title}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = curriculo)}>
                                        Excluir<span class="sr-only"> {curriculo.title}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasCurriculos)} paginas={paginasCurriculos}
                rotulo="currículos" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'vinculo'}
        {#if vinculos.length === 0}
            <p class="sys-vazio">Nenhuma unidade didática vinculada a um currículo.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label="Cadastrados: Vínculos do currículo">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Currículo</th>
                            <th scope="col">Unidade didática</th>
                            <th scope="col">Carga horária</th>
                            <th scope="col">Campo curricular</th>
                            <th scope="col">Módulo</th>
                            <th scope="col">Período</th>
                            <th scope="col">Cursos</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each vinculosPagina as vinculo (vinculo.id)}
                            <TableBodyRow>
                                <td>{vinculo.id}</td>
                                <td>{vinculo.curriculonome || SEM_DATA}</td>
                                <td>{vinculo.unidadecurricularnome || SEM_DATA}</td>
                                <td>{vinculo.cargahoraria}</td>
                                <td>{vinculo.camponome || SEM_DATA}</td>
                                <td>{vinculo.modulonome || SEM_DATA}</td>
                                <td>{vinculo.periodonome || SEM_DATA}</td>
                                <td>{vinculo.cursos.length > 0 ? vinculo.cursos.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(vinculo, 'vinculo')}>
                                        Editar<span class="sr-only"> vínculo de {vinculo.unidadecurricularnome}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(vinculo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> vínculo de {vinculo.unidadecurricularnome}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = vinculo)}>
                                        Excluir<span class="sr-only"> vínculo de {vinculo.unidadecurricularnome}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasVinculos)} paginas={paginasVinculos}
                rotulo="vínculos do currículo" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'prerequisito'}
        {#if vinculos.length === 0}
            <p class="sys-vazio">Nenhuma unidade didática vinculada a um currículo.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Pré-requisitos da unidade didática">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Currículo</th>
                            <th scope="col">Unidade didática</th>
                            <th scope="col">Pré-requisitos</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroPrerequisito.id} />
                            <FiltroColuna rotulo="Currículo" bind:valor={filtroPrerequisito.curriculo} />
                            <FiltroColuna rotulo="Unidade didática" bind:valor={filtroPrerequisito.unidade} />
                            <FiltroColuna rotulo="Pré-requisitos" bind:valor={filtroPrerequisito.prerequisitos} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if vinculosPrerequisitoPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhum pré-requisito encontrado com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each vinculosPrerequisitoPagina as vinculo (vinculo.id)}
                            <TableBodyRow>
                                <!-- Só o vínculo que tem pré-requisitos entra na seleção em lote. -->
                                {#if vinculo.prerequisitos.length > 0}
                                    <td><SelecaoCaixa id={vinculo.id} rotulo={vinculo.unidadecurricularnome}
                                        bind:selecionados /></td>
                                {:else}
                                    <td></td>
                                {/if}
                                <td><code title="Use Nome#id no CSV para desambiguar">{vinculo.id}</code></td>
                                <td>{vinculo.curriculonome || SEM_DATA}</td>
                                <td>{vinculo.unidadecurricularnome || SEM_DATA}</td>
                                <td>{vinculo.prerequisitos.length > 0 ? vinculo.prerequisitos.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(vinculo, 'prerequisito')}>
                                        Editar<span class="sr-only"> pré-requisitos de {vinculo.unidadecurricularnome}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(vinculo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {vinculo.unidadecurricularnome}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        disabled={vinculo.prerequisitos.length === 0}
                                        onclick={() => (prerequisitoExcluir = vinculo)}>
                                        Excluir<span class="sr-only"> pré-requisitos de {vinculo.unidadecurricularnome}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasPrerequisitos)} paginas={paginasPrerequisitos}
                rotulo="pré-requisitos" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'avaliacao_tipo'}
        {#if avaliacaotipos.length === 0}
            <p class="sys-vazio">Nenhuma modalidade de avaliação cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de avaliação">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Arquivado</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                        <tr class="gs-filtros">
                            <th scope="col"><span class="sr-only">Filtros</span></th>
                            <FiltroColuna rotulo="ID" bind:valor={filtroAvaliacaoTipo.id} />
                            <FiltroColuna rotulo="Título" bind:valor={filtroAvaliacaoTipo.titulo} />
                            <FiltroColuna rotulo="Descrição" bind:valor={filtroAvaliacaoTipo.descricao} />
                            <FiltroColuna rotulo="Arquivado" bind:valor={filtroAvaliacaoTipo.arquivado} />
                            <th scope="col"><span class="sr-only">Sem filtro em ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#if avaliacaotiposPagina.length === 0}
                            <tr>
                                <td colspan="6" class="sys-muted gs-filtro-vazio">
                                    Nenhuma modalidade de avaliação encontrada com os filtros.
                                </td>
                            </tr>
                        {/if}
                        {#each avaliacaotiposPagina as tipo (tipo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={tipo.id} rotulo={tipo.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{tipo.id}</code></td>
                                <td>{tipo.title}</td>
                                <td>{tipo.description || SEM_DATA}</td>
                                <td>{textoArquivado(tipo.arquivado)}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = tipo)}>
                                        Excluir<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasAvaliacaoTipos)} paginas={paginasAvaliacaoTipos}
                rotulo="modalidades de avaliação" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if avaliacoes.length === 0}
            <p class="sys-vazio">Nenhuma avaliação da aprendizagem cadastrada.</p>
        {:else}
            <div class="gs-lista-tabela">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Avaliação da aprendizagem">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Modalidades de avaliação</th>
                            <th scope="col">Unidades didáticas</th>
                            <th scope="col">Ementas</th>
                            <th scope="col">Quizzes</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each avaliacoesPagina as avaliacao (avaliacao.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={avaliacao.id} rotulo={avaliacao.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{avaliacao.id}</code></td>
                                <td>{avaliacao.title}</td>
                                <td>{avaliacao.description || SEM_DATA}</td>
                                <td>{avaliacao.sigla || SEM_DATA}</td>
                                <td>{avaliacao.tipos.length > 0 ? avaliacao.tipos.join(', ') : SEM_DATA}</td>
                                <td>{avaliacao.unidades.length > 0 ? avaliacao.unidades.join(', ') : SEM_DATA}</td>
                                <td>{avaliacao.ementas.length > 0 ? avaliacao.ementas.join(', ') : SEM_DATA}</td>
                                <td>{avaliacao.quizzes.length > 0 ? avaliacao.quizzes.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(avaliacao)}>
                                        Editar<span class="sr-only"> {avaliacao.title}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(avaliacao, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {avaliacao.title}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = avaliacao)}>
                                        Excluir<span class="sr-only"> {avaliacao.title}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaEfetiva(pagina, paginasAvaliacoes)} paginas={paginasAvaliacoes}
                rotulo="avaliações" aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null || prerequisitoExcluir !== null}
    titulo={prerequisitoExcluir ? 'Excluir pré-requisitos'
        : paraExcluir ? TITULO_EXCLUSAO[paraExcluir.entidade] ?? 'Excluir' : ''}
    mensagem={prerequisitoExcluir
        ? `Excluir os pré-requisitos de "${prerequisitoExcluir.unidadecurricularnome}"? As relações escolhidas serão removidas do vínculo; a ação fica no histórico de auditoria.`
        : paraExcluir
            ? `Excluir "${rotuloExclusao}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
            : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => {
        paraExcluir = null;
        prerequisitoExcluir = null;
    }}
/>
