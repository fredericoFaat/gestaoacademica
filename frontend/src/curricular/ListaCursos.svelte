<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA, dataCurta } from '../lib/datas';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import SelecaoLote from '../lib/SelecaoLote.svelte';
    import SelecaoCaixa from '../lib/SelecaoCaixa.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
    import { CSV_CURSOS } from './types';
    import type {
        CursoAcademico,
        EntidadeCursoAcademico,
        RegistroCursoAcademico,
        TipoCursoAcademico,
        VinculoCurso,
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
        entidade: EntidadeCursoAcademico;
        versao?: number;
        aoEditar: (registro: RegistroCursoAcademico) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroCursoAcademico, gatilho: HTMLElement) => void;
    } = $props();

    const TITULO_EXCLUSAO: Record<EntidadeCursoAcademico, string> = {
        curso_tipo: 'Excluir modalidade de curso',
        curso: 'Excluir curso acadêmico',
        projeto: 'Excluir projeto pedagógico',
        curso_vinculo: 'Excluir vínculo do curso',
    };
    const MENSAGEM_EXCLUSAO: Record<EntidadeCursoAcademico, string> = {
        curso_tipo: 'Modalidade de curso excluída.',
        curso: 'Curso acadêmico excluído.',
        projeto: 'Projeto pedagógico excluído.',
        curso_vinculo: 'Vínculo do curso excluído.',
    };

    let tipos = $state<TipoCursoAcademico[]>([]);
    let cursos = $state<CursoAcademico[]>([]);
    let vinculos = $state<VinculoCurso[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroCursoAcademico | null>(null);
    // Seleção em lote (§16) das etapas com tabela própria do fluxo de cursos.
    let selecionados = $state<number[]>([]);
    let itensLote = $derived(entidade === 'curso_tipo' ? tipos
        : entidade === 'curso' ? cursos : vinculos);
    let geracao = 0;
    // Cadastrados paginados de 5 em 5, na lista da etapa aberta (§6).
    let pagina = $state(1);
    let paginas = $derived(totalPaginas(itensLote));
    let paginaMostrada = $derived(Math.min(pagina, paginas));
    // O tipo explícito é a união das etapas: sem ele o TS fixa a primeira lista.
    let itensLotePagina = $derived(paginar<RegistroCursoAcademico>(itensLote, pagina));
    let tiposPagina = $derived(paginar(tipos, pagina));
    let cursosPagina = $derived(paginar(cursos, pagina));
    let vinculosPagina = $derived(paginar(vinculos, pagina));

    // O Novo do curso grava o vínculo junto com o cadastro, então a lista mostra
    // os mesmos campos da seção Vínculo do curso. Um curso pode ter mais de um
    // vínculo: os nomes são agregados sem repetir.
    let vinculosPorCurso = $derived.by(() => {
        const mapa = new Map<number, VinculoCurso[]>();
        for (const vinculo of vinculos) {
            const lista = mapa.get(vinculo.cursoid) ?? [];
            lista.push(vinculo);
            mapa.set(vinculo.cursoid, lista);
        }
        return mapa;
    });

    /** Nomes de um campo único do vínculo (projeto, currículo ou perfil). */
    function nomeDoVinculo(cursoid: number, campo: 'projetonome' | 'curriculonome' | 'perfilnome'): string {
        const nomes = (vinculosPorCurso.get(cursoid) ?? [])
            .map((vinculo) => vinculo[campo])
            .filter((nome) => nome !== '');
        return nomes.length > 0 ? [...new Set(nomes)].join(', ') : SEM_DATA;
    }

    /** Nomes de um campo de lista do vínculo (turmas ou especialidades). */
    function listaDoVinculo(cursoid: number, campo: 'turmas' | 'especialidades'): string {
        const nomes = (vinculosPorCurso.get(cursoid) ?? []).flatMap((vinculo) => vinculo[campo]);
        return nomes.length > 0 ? [...new Set(nomes)].join(', ') : SEM_DATA;
    }
    let etapaAnterior = '';
    $effect(() => {
        // Trocar de etapa começa na primeira página daquela lista.
        if (etapaAnterior === entidade) return;
        etapaAnterior = entidade;
        pagina = 1;
    });

    /** Carrega tipos, cursos e vínculos do fluxo. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            tipos: TipoCursoAcademico[];
            cursos: CursoAcademico[];
            vinculos: VinculoCurso[];
        }>(config.apiUrl, config.sesskey, 'curso_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
            cursos = r.cursos;
            vinculos = r.vinculos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o registro depois da confirmação; as cascatas ficam no serviço. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = alvo.entidade === 'curso_vinculo'
            ? await operationApi(config.apiUrl, config.sesskey, 'curso_vinculo_excluir', { id: alvo.id })
            : await operationApi(config.apiUrl, config.sesskey, 'curso_excluir', {
                entidade: alvo.entidade,
                id: alvo.id,
            });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(MENSAGEM_EXCLUSAO[alvo.entidade]);
        await carregar();
    }

    /** Nome do registro na confirmação (vínculo não tem nome próprio). */
    function nomeDe(registro: RegistroCursoAcademico): string {
        if (registro.entidade !== 'curso_vinculo') return registro.name;
        return `${registro.cursonome} · ${registro.projetonome} · ${registro.curriculonome}`
            + ` · ${registro.perfilnome}`;
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={CSV_CURSOS[entidade]} {aoErro} />
    {#if entidade !== 'projeto'}
        <!-- O projeto pedagógico tem a lista própria (ListaProjetos): aqui só as três etapas do curso. -->
        <SelecaoLote {config} {entidade} itens={itensLotePagina} bind:selecionados {aoErro} {aoSucesso} />
    {/if}
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'curso_tipo'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhuma modalidade de curso cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Modalidade de curso">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Descrição</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tiposPagina as tipo (tipo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={tipo.id} rotulo={tipo.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{tipo.id}</code></td>
                                <td>{tipo.title}</td>
                                <td>{tipo.description || SEM_DATA}</td>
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
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="modalidades de curso"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else if entidade === 'curso'}
        {#if cursos.length === 0}
            <p class="sys-vazio">Nenhum curso acadêmico cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <Table hoverable={true} striped={true} border={false}
                    class="sys-tabela gs-cadastrados-tabela" aria-label="Cadastrados: Curso acadêmico">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Modalidade de curso</th>
                            <th scope="col">Início em</th>
                            <th scope="col">Término em</th>
                            <th scope="col">Descrição</th>
                            <th scope="col">Projeto pedagógico</th>
                            <th scope="col">Currículo</th>
                            <th scope="col">Perfil por competências</th>
                            <th scope="col">Turmas</th>
                            <th scope="col">Especialidades</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each cursosPagina as curso (curso.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={curso.id} rotulo={curso.title} bind:selecionados /></td>
                                <td><code title="Use Nome#id no CSV para desambiguar">{curso.id}</code></td>
                                <td>{curso.title}</td>
                                <td>{curso.sigla || SEM_DATA}</td>
                                <td>{curso.tiponome || SEM_DATA}</td>
                                <td>{curso.datainicio ? dataCurta(curso.datainicio) : SEM_DATA}</td>
                                <td>{curso.datafim ? dataCurta(curso.datafim) : SEM_DATA}</td>
                                <td>{curso.description || SEM_DATA}</td>
                                <td>{nomeDoVinculo(curso.id, 'projetonome')}</td>
                                <td>{nomeDoVinculo(curso.id, 'curriculonome')}</td>
                                <td>{nomeDoVinculo(curso.id, 'perfilnome')}</td>
                                <td>{listaDoVinculo(curso.id, 'turmas')}</td>
                                <td>{listaDoVinculo(curso.id, 'especialidades')}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(curso)}>
                                        Editar<span class="sr-only"> {curso.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(curso, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {curso.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = curso)}>
                                        Excluir<span class="sr-only"> {curso.name}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="cursos acadêmicos"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {:else}
        {#if vinculos.length === 0}
            <p class="sys-vazio">Nenhum vínculo de curso cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label="Cadastrados: Vínculo do curso">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Seleção</span></th>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Curso acadêmico</th>
                            <th scope="col">Projeto pedagógico</th>
                            <th scope="col">Currículo</th>
                            <th scope="col">Perfil por competências</th>
                            <th scope="col">Turmas</th>
                            <th scope="col">Especialidades</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each vinculosPagina as vinculo (vinculo.id)}
                            <TableBodyRow>
                                <td><SelecaoCaixa id={vinculo.id} rotulo={vinculo.title} bind:selecionados /></td>
                                <td>{vinculo.id}</td>
                                <td>{vinculo.title || SEM_DATA}</td>
                                <td>{vinculo.cursonome || SEM_DATA}</td>
                                <td>{vinculo.projetonome || SEM_DATA}</td>
                                <td>{vinculo.curriculonome || SEM_DATA}</td>
                                <td>{vinculo.perfilnome || SEM_DATA}</td>
                                <td>{vinculo.turmas.length > 0 ? vinculo.turmas.join(', ') : SEM_DATA}</td>
                                <td>{vinculo.especialidades.length > 0 ? vinculo.especialidades.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={() => aoEditar(vinculo)}>
                                        Editar<span class="sr-only"> {nomeDe(vinculo)}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                        onclick={(e) => aoDetalhar(vinculo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {nomeDe(vinculo)}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                        onclick={() => (paraExcluir = vinculo)}>
                                        Excluir<span class="sr-only"> {nomeDe(vinculo)}</span>
                                    </button>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
            <Paginacao pagina={paginaMostrada} paginas={paginas} rotulo="vínculos de curso"
                aoMudar={(nova) => (pagina = nova)} />
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={paraExcluir ? TITULO_EXCLUSAO[paraExcluir.entidade] : ''}
    mensagem={paraExcluir
        ? `Excluir "${nomeDe(paraExcluir)}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
