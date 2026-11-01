<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import BotaoExportar from '../gestao/BotaoExportar.svelte';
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
    let geracao = 0;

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
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'curso_tipo'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhuma modalidade de curso cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela" aria-label="Cadastrados: Modalidade de curso">
                    <thead>
                        <tr>
                            <!-- O tipo não tem Nome: o código é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.id}</td>
                                <td>{tipo.title}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-xs"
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
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'curso'}
        {#if cursos.length === 0}
            <p class="sys-vazio">Nenhum curso acadêmico cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela" aria-label="Cadastrados: Curso acadêmico">
                    <thead>
                        <tr>
                            <!-- O curso não tem Nome nem Descrição: o Título é o rótulo. -->
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Sigla</th>
                            <th scope="col">Modalidade de curso</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each cursos as curso (curso.id)}
                            <tr>
                                <td>{curso.id}</td>
                                <td>{curso.title}</td>
                                <td>{curso.sigla || SEM_DATA}</td>
                                <td>{curso.tiponome || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-xs"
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
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else}
        {#if vinculos.length === 0}
            <p class="sys-vazio">Nenhum vínculo de curso cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela" aria-label="Cadastrados: Vínculo do curso">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Título</th>
                            <th scope="col">Curso acadêmico</th>
                            <th scope="col">Projeto pedagógico</th>
                            <th scope="col">Currículo</th>
                            <th scope="col">Perfil de egresso</th>
                            <th scope="col">Turmas</th>
                            <th scope="col">Especialidades</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each vinculos as vinculo (vinculo.id)}
                            <tr>
                                <td>{vinculo.id}</td>
                                <td>{vinculo.title || SEM_DATA}</td>
                                <td>{vinculo.cursonome || SEM_DATA}</td>
                                <td>{vinculo.projetonome || SEM_DATA}</td>
                                <td>{vinculo.curriculonome || SEM_DATA}</td>
                                <td>{vinculo.perfilnome || SEM_DATA}</td>
                                <td>{vinculo.turmas.length > 0 ? vinculo.turmas.join(', ') : SEM_DATA}</td>
                                <td>{vinculo.especialidades.length > 0 ? vinculo.especialidades.join(', ') : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-xs"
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
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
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
