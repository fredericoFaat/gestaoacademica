<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import CompetenciasForm from './CompetenciasForm.svelte';
    import ListaCompetencias from './ListaCompetencias.svelte';
    import DetalheCompetencia from './DetalheCompetencia.svelte';
    import FuncoesForm from './FuncoesForm.svelte';
    import ListaFuncoes from './ListaFuncoes.svelte';
    import DetalheFuncao from './DetalheFuncao.svelte';
    import UnidadesForm from './UnidadesForm.svelte';
    import ListaUnidades from './ListaUnidades.svelte';
    import DetalheUnidade from './DetalheUnidade.svelte';
    import CurriculosForm from './CurriculosForm.svelte';
    import ListaCurriculos from './ListaCurriculos.svelte';
    import DetalheCurriculo from './DetalheCurriculo.svelte';
    import ProjetosForm from './ProjetosForm.svelte';
    import ListaProjetos from './ListaProjetos.svelte';
    import DetalheProjeto from './DetalheProjeto.svelte';
    import CursosForm from './CursosForm.svelte';
    import ListaCursos from './ListaCursos.svelte';
    import DetalheCurso from './DetalheCurso.svelte';
    import type {
        EntidadeCompetencia,
        EntidadeCurriculo,
        EntidadeCursoAcademico,
        EntidadeFuncao,
        EntidadeProjeto,
        EntidadeUnidade,
        RegistroCompetencia,
        RegistroCurriculo,
        RegistroCursoAcademico,
        RegistroFuncao,
        RegistroPedagogico,
        RegistroProjeto,
        RegistroUnidade,
    } from './types';

    let { config }: { config: ConfigApp } = $props();

    type Fluxo = 'competencias' | 'funcoes' | 'unidades' | 'curriculos' | 'projetos' | 'cursos';
    type Secao = 'novo' | 'cadastrados';
    type Etapa = EntidadeCompetencia | EntidadeFuncao | EntidadeUnidade | EntidadeCurriculo
        | EntidadeProjeto | EntidadeCursoAcademico;
    type Passo = { valor: Etapa; rotulo: string };

    let drawerAberto = $state(false);
    let secaoAtiva = $state<Secao>('novo');
    // Cada atalho abre o seu fluxo na primeira etapa.
    let fluxo = $state<Fluxo>('competencias');
    let etapa = $state<Etapa>('tipo');
    let editando = $state<RegistroPedagogico | null>(null);
    // Contador de mudanças: cada salvar ou excluir recarrega a lista.
    let versao = $state(0);
    let painel: HTMLElement | null = $state(null);
    // Gatilho do drawer para devolver o foco ao fechar (§17).
    let gatilho: HTMLElement | null = null;
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();
    // Detalhe somente leitura elevado ao App, independente do drawer (§12).
    let detalhe = $state<{ registro: RegistroPedagogico; gatilho: HTMLElement | null } | null>(null);

    const PASSOS_COMPETENCIAS: Passo[] = [
        { valor: 'tipo', rotulo: 'Tipo de competência' },
        { valor: 'competencia', rotulo: 'Competência' },
        { valor: 'perfil', rotulo: 'Perfil' },
    ];
    const PASSOS_FUNCOES: Passo[] = [
        { valor: 'funcao', rotulo: 'Função operacional' },
        { valor: 'contexto', rotulo: 'Contexto de emprego' },
    ];
    const PASSOS_UNIDADES: Passo[] = [
        { valor: 'tipo_uc', rotulo: 'Tipo de unidade curricular' },
        { valor: 'unidade', rotulo: 'Unidade curricular' },
        { valor: 'ementa', rotulo: 'Ementa' },
        { valor: 'elemento', rotulo: 'Elemento curricular' },
    ];
    const PASSOS_CURRICULOS: Passo[] = [
        { valor: 'modulo', rotulo: 'Tipo de módulo' },
        { valor: 'periodo', rotulo: 'Tipo de período' },
        { valor: 'curriculo', rotulo: 'Currículo' },
        { valor: 'vinculo', rotulo: 'Vínculos' },
        { valor: 'prerequisito', rotulo: 'Pré-requisitos' },
        { valor: 'avaliacao_tipo', rotulo: 'Tipo de avaliação' },
        { valor: 'avaliacao', rotulo: 'Avaliação' },
    ];
    const PASSOS_PROJETOS: Passo[] = [
        { valor: 'projeto', rotulo: 'Projeto pedagógico' },
        { valor: 'projeto_vinculo', rotulo: 'Vínculos' },
    ];
    const PASSOS_CURSOS: Passo[] = [
        { valor: 'curso_tipo', rotulo: 'Tipo de curso' },
        { valor: 'curso', rotulo: 'Curso acadêmico' },
        { valor: 'curso_vinculo', rotulo: 'Vínculos' },
    ];
    let passos = $derived(
        fluxo === 'curriculos' ? PASSOS_CURRICULOS
            : fluxo === 'projetos' ? PASSOS_PROJETOS
                : fluxo === 'cursos' ? PASSOS_CURSOS
                    : fluxo === 'unidades' ? PASSOS_UNIDADES
                        : fluxo === 'funcoes' ? PASSOS_FUNCOES : PASSOS_COMPETENCIAS,
    );
    let indice = $derived(passos.findIndex((passo) => passo.valor === etapa));
    let titulo = $derived.by(() => {
        if (fluxo === 'projetos') {
            if (secaoAtiva === 'cadastrados') {
                return etapa === 'projeto'
                    ? 'Cadastrados: projeto pedagógico' : 'Cadastrados: vínculos do projeto pedagógico';
            }
            return etapa === 'projeto'
                ? 'Novo projeto pedagógico de curso' : 'Novos vínculos do projeto pedagógico';
        }
        if (fluxo === 'cursos') {
            const nomes: Record<EntidadeCursoAcademico, string> = {
                curso_tipo: 'tipo de curso acadêmico',
                curso: 'curso acadêmico',
                curso_vinculo: 'vínculos do curso acadêmico',
            };
            const nome = nomes[etapa as EntidadeCursoAcademico] ?? '';
            return secaoAtiva === 'cadastrados' ? `Cadastrados: ${nome}` : `Novo: ${nome}`;
        }
        if (fluxo === 'curriculos') {
            const nomes: Record<EntidadeCurriculo, string> = {
                modulo: 'tipo de módulo',
                periodo: 'tipo de período',
                curriculo: 'currículo',
                vinculo: 'vínculos do currículo',
                prerequisito: 'pré-requisitos da unidade curricular',
                avaliacao_tipo: 'tipo de avaliação',
                avaliacao: 'avaliação',
            };
            const nome = nomes[etapa as EntidadeCurriculo] ?? '';
            const plural = etapa === 'modulo' || etapa === 'periodo' || etapa === 'avaliacao_tipo';
            if (secaoAtiva === 'cadastrados') {
                return `Cadastrados: ${nome}`;
            }
            return plural ? `Novo ${nome}` : `Novo: ${nome}`;
        }
        if (secaoAtiva === 'cadastrados') {
            if (fluxo === 'funcoes') {
                return etapa === 'contexto' ? 'Contextos de emprego cadastrados' : 'Funções operacionais cadastradas';
            }
            if (fluxo === 'unidades') {
                return etapa === 'tipo_uc' ? 'Tipos de unidade curricular cadastrados'
                    : etapa === 'unidade' ? 'Unidades curriculares cadastradas'
                        : etapa === 'ementa' ? 'Ementas cadastradas' : 'Elementos curriculares cadastrados';
            }
            return etapa === 'tipo' ? 'Tipos de competência cadastrados'
                : etapa === 'perfil' ? 'Perfis cadastrados' : 'Competências cadastradas';
        }
        if (fluxo === 'funcoes') {
            return etapa === 'contexto' ? 'Novo contexto de emprego' : 'Nova função operacional';
        }
        if (fluxo === 'unidades') {
            return etapa === 'tipo_uc' ? 'Novo tipo de unidade curricular'
                : etapa === 'unidade' ? 'Nova unidade curricular'
                    : etapa === 'ementa' ? 'Nova ementa' : 'Novo elemento curricular';
        }
        return etapa === 'tipo' ? 'Novo tipo de competência'
            : etapa === 'perfil' ? 'Novo perfil' : 'Nova competência';
    });

    /** Abre o drawer no fluxo escolhido e move o foco para o painel. */
    async function abrir(evento: MouseEvent, fluxoEscolhido: Fluxo): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        fluxo = fluxoEscolhido;
        secaoAtiva = 'novo';
        etapa = fluxoEscolhido === 'funcoes' ? 'funcao'
            : fluxoEscolhido === 'unidades' ? 'tipo_uc'
                : fluxoEscolhido === 'curriculos' ? 'modulo'
                    : fluxoEscolhido === 'projetos' ? 'projeto'
                        : fluxoEscolhido === 'cursos' ? 'curso_tipo' : 'tipo';
        editando = null;
        drawerAberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha o drawer e devolve o foco ao atalho; o detalhe continua aberto. */
    async function fechar(): Promise<void> {
        drawerAberto = false;
        editando = null;
        await tick();
        gatilho?.focus();
    }

    /** Troca a etapa sem mudar a seção; sair da edição limpa o registro. */
    function irPara(valor: Etapa): void {
        if (valor !== etapa) editando = null;
        etapa = valor;
    }

    function proximo(): void {
        const alvo = passos[indice + 1];
        if (alvo) irPara(alvo.valor);
    }

    function voltar(): void {
        const alvo = passos[indice - 1];
        if (alvo) irPara(alvo.valor);
    }

    /** Abre o registro na aba Novo, no fluxo e na etapa dele. */
    function editar(
        registro: RegistroPedagogico,
        etapaDestino?: EntidadeCurriculo | EntidadeProjeto | EntidadeCursoAcademico,
    ): void {
        if (registro.entidade === 'funcao' || registro.entidade === 'contexto') {
            fluxo = 'funcoes';
        } else if (registro.entidade === 'tipo_uc' || registro.entidade === 'unidade'
            || registro.entidade === 'ementa' || registro.entidade === 'elemento') {
            fluxo = 'unidades';
        } else if (registro.entidade === 'modulo' || registro.entidade === 'periodo'
            || registro.entidade === 'curriculo' || registro.entidade === 'vinculo'
            || registro.entidade === 'avaliacao_tipo' || registro.entidade === 'avaliacao') {
            fluxo = 'curriculos';
        } else if (registro.entidade === 'projeto') {
            fluxo = 'projetos';
        } else if (registro.entidade === 'curso_tipo' || registro.entidade === 'curso') {
            fluxo = 'cursos';
        } else {
            fluxo = 'competencias';
        }
        etapa = etapaDestino ?? registro.entidade;
        editando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicao(): void {
        editando = null;
    }

    /** Salvar limpa a edição e recarrega a lista de Cadastrados. */
    function salvo(mensagem: string): void {
        editando = null;
        versao++;
        toasts?.mostrar('success', mensagem);
    }

    function erro(mensagem: string): void {
        toasts?.mostrar('error', mensagem);
    }

    function sucesso(mensagem: string): void {
        versao++;
        toasts?.mostrar('success', mensagem);
    }

    function abrirDetalhe(registro: RegistroPedagogico, gatilhoDetalhe: HTMLElement): void {
        detalhe = { registro, gatilho: gatilhoDetalhe };
    }

    /**
     * Abre, a partir do detalhe da ementa, o detalhe de um elemento curricular.
     * O foco de retorno continua sendo o gatilho que abriu a ementa.
     */
    async function abrirElemento(id: number): Promise<void> {
        const r = await operationApi<{ registro: RegistroUnidade }>(
            config.apiUrl, config.sesskey, 'unidade_detalhar', { entidade: 'elemento', id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        detalhe = { registro: r.registro, gatilho: detalhe?.gatilho ?? null };
    }

    async function fecharDetalhe(): Promise<void> {
        const alvo = detalhe?.gatilho ?? null;
        detalhe = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /** Esc em camadas (§12/§17): detalhe primeiro, depois o drawer. */
    function aoTeclar(evento: KeyboardEvent): void {
        if (document.querySelector('dialog[open]')) return;
        if (drawerAberto && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape') return;
        if (detalhe) {
            void fecharDetalhe();
            return;
        }
        if (drawerAberto) void fechar();
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-app">
    <div class="sys-card-atalho gs-atalhos">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'competencias')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z" />
                <path d="m9 12 2 2 4-4" />
            </svg>
            <span>Novas competências e perfis</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'funcoes')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16" />
                <rect width="20" height="14" x="2" y="6" rx="2" />
            </svg>
            <span>Novas funções e contextos</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'unidades')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 7v14" />
                <path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" />
            </svg>
            <span>Nova unidade curricular</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'curriculos')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M10 2v8l3-3 3 3V2" />
                <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20" />
            </svg>
            <span>Novo currículo</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'projetos')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z" />
                <path d="M14 2v5a1 1 0 0 0 1 1h5" />
                <path d="m9 15 2 2 4-4" />
            </svg>
            <span>Novo projeto pedagógico</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'cursos')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M14 21v-3a2 2 0 0 0-4 0v3" />
                <path d="M18 4.933V21" />
                <path d="m4 6 7.106-3.79a2 2 0 0 1 1.788 0L20 6" />
                <path d="m6 11-3.52 2.147a1 1 0 0 0-.48.854V19a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5a1 1 0 0 0-.48-.853L18 11" />
                <path d="M6 4.933V21" />
                <circle cx="12" cy="9" r="2" />
            </svg>
            <span>Novo curso acadêmico</span>
        </button>
    </div>
</div>

<ToastStack bind:this={toasts} />

{#if drawerAberto}
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-ped-drawer-titulo"
        tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-ped-drawer-titulo">{titulo}</h2>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-drawer-corpo">
            <nav class="gs-menu" aria-label="Seções do cadastro">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'novo'} aria-label="Novo" data-dica="Novo"
                    aria-current={secaoAtiva === 'novo' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'novo')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M5 12h14" /><path d="M12 5v14" />
                    </svg>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'cadastrados'} aria-label="Cadastrados"
                    data-dica="Cadastrados" aria-current={secaoAtiva === 'cadastrados' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'cadastrados')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M3 5h.01" /><path d="M3 12h.01" /><path d="M3 19h.01" />
                        <path d="M8 5h13" /><path d="M8 12h13" /><path d="M8 19h13" />
                    </svg>
                </button>
            </nav>

            <div class="gs-conteudo">
                <div class="gs-passos">
                    <ul class="sys-steps gs-steps gs-tipos" aria-label="Etapas do cadastro">
                        {#each passos as passo, i (passo.valor)}
                            <li class="sys-step" class:sys-step-primary={i <= indice}>
                                <button type="button" class="gs-step-btn"
                                    aria-current={etapa === passo.valor ? 'step' : undefined}
                                    onclick={() => irPara(passo.valor)}>
                                    {passo.rotulo}
                                </button>
                            </li>
                        {/each}
                    </ul>

                    <div class="gs-nav-passos">
                        {#if indice > 0}
                            <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                        {/if}
                        {#if indice >= 0 && indice < passos.length - 1}
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>
                                Próximo
                            </button>
                        {/if}
                    </div>
                </div>

                {#if secaoAtiva === 'novo'}
                    {#key `${fluxo}-${etapa}-${editando?.id ?? 0}`}
                        {#if fluxo === 'curriculos'}
                            <CurriculosForm {config} entidade={etapa as EntidadeCurriculo}
                                registro={editando as RegistroCurriculo | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {:else if fluxo === 'projetos'}
                            <ProjetosForm {config} entidade={etapa as EntidadeProjeto}
                                registro={editando as RegistroProjeto | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {:else if fluxo === 'cursos'}
                            <CursosForm {config} entidade={etapa as EntidadeCursoAcademico}
                                registro={editando as RegistroCursoAcademico | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {:else if fluxo === 'funcoes'}
                            <FuncoesForm {config} entidade={etapa as EntidadeFuncao}
                                registro={editando as RegistroFuncao | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {:else if fluxo === 'unidades'}
                            <UnidadesForm {config} entidade={etapa as EntidadeUnidade}
                                registro={editando as RegistroUnidade | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {:else}
                            <CompetenciasForm {config} entidade={etapa as EntidadeCompetencia}
                                registro={editando as RegistroCompetencia | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {/if}
                    {/key}
                {:else}
                    {#if fluxo === 'curriculos'}
                        <ListaCurriculos {config} entidade={etapa as EntidadeCurriculo} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {:else if fluxo === 'projetos'}
                        <ListaProjetos {config} entidade={etapa as EntidadeProjeto} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {:else if fluxo === 'cursos'}
                        <ListaCursos {config} entidade={etapa as EntidadeCursoAcademico} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {:else if fluxo === 'funcoes'}
                        <ListaFuncoes {config} entidade={etapa as EntidadeFuncao} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {:else if fluxo === 'unidades'}
                        <ListaUnidades {config} entidade={etapa as EntidadeUnidade} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {:else}
                        <ListaCompetencias {config} entidade={etapa as EntidadeCompetencia} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {/if}
                {/if}
            </div>
        </div>
    </div>
{/if}

{#if detalhe}
    {#if detalhe.registro.entidade === 'projeto'}
        <DetalheProjeto registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {:else if detalhe.registro.entidade === 'curso_tipo' || detalhe.registro.entidade === 'curso'}
        <DetalheCurso registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {:else if detalhe.registro.entidade === 'modulo' || detalhe.registro.entidade === 'periodo'
        || detalhe.registro.entidade === 'curriculo' || detalhe.registro.entidade === 'vinculo'
        || detalhe.registro.entidade === 'avaliacao_tipo' || detalhe.registro.entidade === 'avaliacao'}
        <DetalheCurriculo registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {:else if detalhe.registro.entidade === 'funcao' || detalhe.registro.entidade === 'contexto'}
        <DetalheFuncao registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {:else if detalhe.registro.entidade === 'tipo_uc' || detalhe.registro.entidade === 'unidade'
        || detalhe.registro.entidade === 'ementa' || detalhe.registro.entidade === 'elemento'}
        <DetalheUnidade registro={detalhe.registro} aoFechar={fecharDetalhe}
            aoAbrirElemento={abrirElemento} />
    {:else}
        <DetalheCompetencia registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {/if}
{/if}
