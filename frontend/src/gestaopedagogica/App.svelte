<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import type { ConfigApp } from '../lib/mount';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import UploadMassa from '../gestaoservicos/UploadMassa.svelte';
    import UnidadesForm from './UnidadesForm.svelte';
    import ListaUnidades from './ListaUnidades.svelte';
    import DetalheUnidade from './DetalheUnidade.svelte';
    import CurriculosForm from './CurriculosForm.svelte';
    import ListaCurriculos from './ListaCurriculos.svelte';
    import DetalheCurriculo from './DetalheCurriculo.svelte';
    import ProjetosForm from './ProjetosForm.svelte';
    import ListaProjetos from './ListaProjetos.svelte';
    import DetalheProjeto from './DetalheProjeto.svelte';
    import DesignUnidades from './DesignUnidades.svelte';
    import ArquivoUnidades from './ArquivoUnidades.svelte';
    import DesignCurriculo from './DesignCurriculo.svelte';
    import CursosForm from './CursosForm.svelte';
    import ListaCursos from './ListaCursos.svelte';
    import DetalheCurso from './DetalheCurso.svelte';
    import type {
        EntidadeCurriculo,
        EntidadeCursoAcademico,
        EntidadeProjeto,
        EntidadeUnidade,
        RegistroCurriculo,
        RegistroCursoAcademico,
        RegistroPedagogico,
        RegistroProjeto,
        RegistroUnidade,
    } from './types';

    let { config }: { config: ConfigApp } = $props();

    type Fluxo = 'unidades' | 'curriculos' | 'cursos';
    type Secao = 'novo' | 'cadastrados' | 'upload' | 'design' | 'arquivo';
    type Etapa = EntidadeUnidade | EntidadeCurriculo
        | EntidadeProjeto | EntidadeCursoAcademico;
    type Passo = { valor: Etapa; rotulo: string };

    let drawerAberto = $state(false);
    let secaoAtiva = $state<Secao>('novo');
    // Cada atalho abre o seu fluxo na primeira etapa.
    let fluxo = $state<Fluxo>('unidades');
    let etapa = $state<Etapa>('tipo_uc');
    let editando = $state<RegistroPedagogico | null>(null);
    // Contador de mudanças: cada salvar ou excluir recarrega a lista.
    let versao = $state(0);
    let painel: HTMLElement | null = $state(null);
    // Gatilho do drawer para devolver o foco ao fechar (§17).
    let gatilho: HTMLElement | null = null;
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();
    // Detalhe somente leitura elevado ao App, independente do drawer (§12).
    let detalhe = $state<{ registro: RegistroPedagogico; gatilho: HTMLElement | null } | null>(null);

    const PASSOS_UNIDADES: Passo[] = [
        { valor: 'tipo_uc', rotulo: 'Tipo de unidade curricular' },
        { valor: 'unidade', rotulo: 'Unidade curricular' },
        { valor: 'ementa', rotulo: 'Ementa' },
        { valor: 'tipo_conteudo', rotulo: 'Tipo de conteúdo de aprendizagem' },
        { valor: 'elemento', rotulo: 'Conteúdo de aprendizagem' },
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
    // Rótulos do fluxo de unidades: mapas em vez de cadeia de ternários, como nos
    // demais fluxos. O título muda por etapa e por seção (Novo x Cadastrados).
    const CADASTRADOS_UNIDADES: Record<EntidadeUnidade, string> = {
        tipo_uc: 'Tipos de unidade curricular cadastrados',
        unidade: 'Unidades curriculares cadastradas',
        ementa: 'Ementas cadastradas',
        tipo_conteudo: 'Tipos de conteúdo de aprendizagem cadastrados',
        elemento: 'Conteúdos de aprendizagem cadastrados',
    };
    const NOVO_UNIDADES: Record<EntidadeUnidade, string> = {
        tipo_uc: 'Novo tipo de unidade curricular',
        unidade: 'Nova unidade curricular',
        ementa: 'Nova ementa',
        tipo_conteudo: 'Novo tipo de conteúdo de aprendizagem',
        elemento: 'Novo conteúdo de aprendizagem',
    };
    const PASSOS_CURSOS: Passo[] = [
        { valor: 'curso_tipo', rotulo: 'Tipo de curso' },
        { valor: 'curso', rotulo: 'Curso' },
        { valor: 'projeto', rotulo: 'Projeto pedagógico' },
        { valor: 'curso_vinculo', rotulo: 'Vínculo' },
    ];
    let passos = $derived(
        fluxo === 'curriculos' ? PASSOS_CURRICULOS
            : fluxo === 'cursos' ? PASSOS_CURSOS : PASSOS_UNIDADES,
    );
    let indice = $derived(passos.findIndex((passo) => passo.valor === etapa));
    let titulo = $derived.by(() => {
        if (secaoAtiva === 'upload') {
            return 'Upload em massa: unidade curricular';
        }
        // A seção Design tem etapas próprias: o título não pode seguir a etapa
        // do formulário, que fica escondida nesse modo.
        if (secaoAtiva === 'arquivo') {
            return 'Arquivo: unidade curricular';
        }
        if (secaoAtiva === 'design') {
            const nomes: Record<Fluxo, string> = {
                unidades: 'unidade curricular',
                curriculos: 'currículo',
                cursos: 'cursos e projetos pedagógicos',
            };
            return `Design: ${nomes[fluxo]}`;
        }
        if (fluxo === 'cursos') {
            const nomes: Record<EntidadeCursoAcademico, string> = {
                curso_tipo: 'tipo de curso acadêmico',
                curso: 'curso acadêmico',
                projeto: 'projeto pedagógico de curso',
                curso_vinculo: 'vínculo do curso acadêmico',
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
        const chave = etapa as EntidadeUnidade;
        if (secaoAtiva === 'cadastrados') {
            return CADASTRADOS_UNIDADES[chave] ?? '';
        }
        return NOVO_UNIDADES[chave] ?? '';
    });

    /** Abre o drawer no fluxo escolhido e move o foco para o painel. */
    async function abrir(evento: MouseEvent, fluxoEscolhido: Fluxo): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        fluxo = fluxoEscolhido;
        secaoAtiva = 'novo';
        etapa = fluxoEscolhido === 'unidades' ? 'tipo_uc'
            : fluxoEscolhido === 'curriculos' ? 'modulo' : 'curso_tipo';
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
        if (registro.entidade === 'tipo_uc' || registro.entidade === 'unidade'
            || registro.entidade === 'ementa' || registro.entidade === 'tipo_conteudo'
            || registro.entidade === 'elemento') {
            fluxo = 'unidades';
        } else if (registro.entidade === 'modulo' || registro.entidade === 'periodo'
            || registro.entidade === 'curriculo' || registro.entidade === 'vinculo'
            || registro.entidade === 'avaliacao_tipo' || registro.entidade === 'avaliacao') {
            fluxo = 'curriculos';
        } else if (registro.entidade === 'projeto') {
            fluxo = 'cursos';
        } else {
            fluxo = 'cursos';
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
     * Abre, a partir do detalhe da ementa, o detalhe de um conteúdo de aprendizagem.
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
            onclick={(evento) => abrir(evento, 'cursos')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M14 21v-3a2 2 0 0 0-4 0v3" />
                <path d="M18 4.933V21" />
                <path d="m4 6 7.106-3.79a2 2 0 0 1 1.788 0L20 6" />
                <path d="m6 11-3.52 2.147a1 1 0 0 0-.48.854V19a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5a1 1 0 0 0-.48-.853L18 11" />
                <path d="M6 4.933V21" />
                <circle cx="12" cy="9" r="2" />
            </svg>
            <span>Novos cursos e projetos pedagógicos</span>
        </button>
    </div>
</div>

<ToastStack bind:this={toasts} />

{#if drawerAberto}
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-drawer" class:gs-drawer-design={secaoAtiva === 'design'}
        role="dialog" aria-modal="true" aria-labelledby="gs-ped-drawer-titulo"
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
                {#if fluxo === 'unidades'}
                    <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                        class:gs-menu-ativo={secaoAtiva === 'upload'} aria-label="Upload em massa"
                        data-dica="Upload em massa"
                        aria-current={secaoAtiva === 'upload' ? 'page' : undefined}
                        onclick={() => (secaoAtiva = 'upload')}>
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                            <path d="M12 3v12" /><path d="m17 8-5-5-5 5" />
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        </svg>
                    </button>
                {/if}
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'design'} aria-label="Design"
                    data-dica="Design" aria-current={secaoAtiva === 'design' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'design')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M15.707 21.293a1 1 0 0 1-1.414 0l-1.586-1.586a1 1 0 0 1 0-1.414l5.586-5.586a1 1 0 0 1 1.414 0l1.586 1.586a1 1 0 0 1 0 1.414z" />
                        <path d="m18 13-1.375-6.874a1 1 0 0 0-.746-.776L3.235 2.028a1 1 0 0 0-1.207 1.207L5.35 15.879a1 1 0 0 0 .776.746L13 18" />
                        <path d="m2.3 2.3 7.286 7.286" />
                        <circle cx="11" cy="11" r="2" />
                    </svg>
                </button>
                {#if fluxo === 'unidades'}
                    <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                        class:gs-menu-ativo={secaoAtiva === 'arquivo'} aria-label="Arquivo"
                        data-dica="Arquivo" aria-current={secaoAtiva === 'arquivo' ? 'page' : undefined}
                        onclick={() => (secaoAtiva = 'arquivo')}>
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                            <rect width="20" height="5" x="2" y="3" rx="1" />
                            <path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8" />
                            <path d="M10 12h4" />
                        </svg>
                    </button>
                {/if}
            </nav>

            <div class="gs-conteudo">
                {#if secaoAtiva !== 'design' && secaoAtiva !== 'arquivo'}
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
                {/if}

                {#if secaoAtiva === 'design'}
                    {#if fluxo === 'unidades'}
                        <DesignUnidades {config} aoSalvo={salvo} />
                    {:else if fluxo === 'curriculos'}
                        <DesignCurriculo {config} aoSalvo={salvo} />
                    {:else}
                        <p class="sys-vazio">Em construção</p>
                    {/if}
                {:else if secaoAtiva === 'arquivo'}
                    {#if fluxo === 'unidades'}
                        <ArquivoUnidades {config} aoSalvo={salvo} />
                    {:else}
                        <p class="sys-vazio">Em construção</p>
                    {/if}
                {:else if secaoAtiva === 'upload'}
                    {#if fluxo === 'unidades'}
                        <p class="sys-muted">
                            Envie um arquivo CSV com as linhas da etapa escolhida. O código das cinco
                            etapas é gerado pelo sistema: a coluna <code>codigo</code> é só referência.
                            Importe na ordem do currículo — tipo, unidade, ementa, tipo de conteúdo e elemento.
                        </p>
                        <UploadMassa {config} entidade={etapa as EntidadeUnidade} aoImportado={salvo} />
                    {:else}
                        <p class="sys-vazio">Em construção</p>
                    {/if}
                {:else if secaoAtiva === 'novo'}
                    {#key `${fluxo}-${etapa}-${editando?.id ?? 0}`}
                        {#if fluxo === 'curriculos'}
                            <CurriculosForm {config} entidade={etapa as EntidadeCurriculo}
                                registro={editando as RegistroCurriculo | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {:else if fluxo === 'cursos'}
                            {#if etapa === 'projeto'}
                                <ProjetosForm {config} registro={editando as RegistroProjeto | null}
                                    aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                            {:else}
                                <CursosForm {config} entidade={etapa as EntidadeCursoAcademico}
                                    registro={editando as RegistroCursoAcademico | null}
                                    aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                            {/if}
                        {:else}
                            <UnidadesForm {config} entidade={etapa as EntidadeUnidade}
                                registro={editando as RegistroUnidade | null}
                                aoSalvo={salvo} aoCancelar={cancelarEdicao} />
                        {/if}
                    {/key}
                {:else}
                    {#if fluxo === 'curriculos'}
                        <ListaCurriculos {config} entidade={etapa as EntidadeCurriculo} versao={versao}
                            aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                    {:else if fluxo === 'cursos'}
                        {#if etapa === 'projeto'}
                            <ListaProjetos {config} versao={versao}
                                aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                        {:else}
                            <ListaCursos {config} entidade={etapa as EntidadeCursoAcademico} versao={versao}
                                aoEditar={editar} aoErro={erro} aoSucesso={sucesso} aoDetalhar={abrirDetalhe} />
                        {/if}
                    {:else}
                        <ListaUnidades {config} entidade={etapa as EntidadeUnidade} versao={versao}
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
    {:else if detalhe.registro.entidade === 'curso_tipo' || detalhe.registro.entidade === 'curso'
        || detalhe.registro.entidade === 'curso_vinculo'}
        <DetalheCurso registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {:else if detalhe.registro.entidade === 'modulo' || detalhe.registro.entidade === 'periodo'
        || detalhe.registro.entidade === 'curriculo' || detalhe.registro.entidade === 'vinculo'
        || detalhe.registro.entidade === 'avaliacao_tipo' || detalhe.registro.entidade === 'avaliacao'}
        <DetalheCurriculo registro={detalhe.registro} aoFechar={fecharDetalhe} />
    {:else if detalhe.registro.entidade === 'tipo_uc' || detalhe.registro.entidade === 'unidade'
        || detalhe.registro.entidade === 'ementa' || detalhe.registro.entidade === 'tipo_conteudo'
        || detalhe.registro.entidade === 'elemento'}
        <DetalheUnidade registro={detalhe.registro} aoFechar={fecharDetalhe}
            aoAbrirElemento={abrirElemento} />
    {/if}
{/if}
