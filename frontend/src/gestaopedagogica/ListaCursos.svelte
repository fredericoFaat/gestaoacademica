<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import type {
        CursoAcademico,
        EntidadeCursoAcademico,
        RegistroCursoAcademico,
        TipoCursoAcademico,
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
        /** A etapa de destino pode diferir da entidade do registro (vínculo edita o curso). */
        aoEditar: (registro: RegistroCursoAcademico, etapa?: EntidadeCursoAcademico) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroCursoAcademico, gatilho: HTMLElement) => void;
    } = $props();

    let tipos = $state<TipoCursoAcademico[]>([]);
    let cursos = $state<CursoAcademico[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroCursoAcademico | null>(null);
    let geracao = 0;

    /** Carrega tipos e cursos, com os nomes dos vínculos do curso. */
    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{ tipos: TipoCursoAcademico[]; cursos: CursoAcademico[] }>(
            config.apiUrl, config.sesskey, 'curso_listar',
        );
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
            cursos = r.cursos;
        } else {
            aoErro(r.error);
        }
    }

    /** Exclui o tipo ou o curso depois da confirmação. */
    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'curso_excluir', {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso(alvo.entidade === 'curso_tipo' ? 'Tipo de curso acadêmico excluído.' : 'Curso acadêmico excluído.');
        await carregar();
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'curso_tipo'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhum tipo de curso acadêmico cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de curso acadêmico">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.name}</td>
                                <td>{tipo.code}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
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
    {:else if cursos.length === 0}
        <p class="sys-vazio">Nenhum curso acadêmico cadastrado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Curso acadêmico">
                <thead>
                    <tr>
                        <th scope="col">Nome</th>
                        <th scope="col">Código</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Projetos pedagógicos</th>
                        <th scope="col">Turmas</th>
                        <th scope="col">Especialidades</th>
                        <th scope="col"><span class="sys-muted">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    {#each cursos as curso (curso.id)}
                        <tr>
                            <td>{curso.name}</td>
                            <td>{curso.code}</td>
                            <td>{curso.tiponome || '—'}</td>
                            <td>{curso.projetos.length > 0 ? curso.projetos.join(', ') : '—'}</td>
                            <td>{curso.turmas.length > 0 ? curso.turmas.join(', ') : '—'}</td>
                            <td>{curso.especialidades.length > 0 ? curso.especialidades.join(', ') : '—'}</td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(curso, entidade === 'curso_vinculo'
                                        ? 'curso_vinculo' : 'curso')}>
                                    Editar<span class="sr-only"> {curso.name}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                    onclick={(e) => aoDetalhar(curso, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {curso.name}</span>
                                </button>
                                {#if entidade === 'curso'}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = curso)}>
                                        Excluir<span class="sr-only"> {curso.name}</span>
                                    </button>
                                {/if}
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
    titulo={paraExcluir?.entidade === 'curso_tipo' ? 'Excluir tipo de curso acadêmico' : 'Excluir curso acadêmico'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
