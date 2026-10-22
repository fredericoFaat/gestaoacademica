<script lang="ts">
    import { tick } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import FormularioCadastro from './FormularioCadastro.svelte';
    import ListaCadastrados from './ListaCadastrados.svelte';
    import ListaSetores from './ListaSetores.svelte';
    import ListaCargos from './ListaCargos.svelte';
    import ListaVinculos from './ListaVinculos.svelte';
    import type { Passo } from './EstruturaForm.svelte';
    import UploadMassa from './UploadMassa.svelte';
    import EstruturaForm from './EstruturaForm.svelte';
    import EnquetesForm from './EnquetesForm.svelte';
    import ListaTiposEnquete from './ListaTiposEnquete.svelte';
    import ListaModelosEnquete from './ListaModelosEnquete.svelte';
    import ListaEnquetes from './ListaEnquetes.svelte';
    import ToastStack from './ToastStack.svelte';
    import type { EntidadeEstrutura, ItemEstrutura, Registro, RegistroEstrutura, TipoCadastro, VinculoEstrutura } from './types';

    // A etapa é compartilhada entre o formulário, a lista e o upload de cada fluxo.
    type EntidadeEnquete = 'tipo' | 'modelo' | 'enquete';
    type PassoFluxo = TipoCadastro | Passo | EntidadeEnquete;
    type ItemPasso = { valor: PassoFluxo; rotulo: string };

    let { config }: { config: ConfigApp } = $props();

    let drawerAberto = $state(false);
    let painel: HTMLElement | null = $state(null);
    // Gatilho guardado para devolver o foco ao fechar (AGENTS.md §12).
    let gatilho: HTMLElement | null = null;
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();
    // Tipo ativo do formulário e da lista: a etapa é o contexto de Cadastrados (§13).
    let tipoAtivo = $state<TipoCadastro>('grupo');
    let registroEditando = $state<Registro | null>(null);
    // Contador de mudanças nos cadastros: cada salvar, editar ou excluir incrementa,
    // e a lista de Cadastrados recarrega ao vê-lo mudar.
    let versaoCadastros = $state(0);
    // Detalhe aberto: o drawer esquerdo fica não modal (sem fundo que bloqueie e sem fechar por clique fora),
    // para a navegação do plugin continuar disponível (§12).
    let detalheAberto = $state(false);
    // Fluxo da estrutura organizacional: setor, cargo e vínculo, em painel próprio no drawer.
    let estruturaAberta = $state(false);
    // Registro da estrutura em edição; o formulário recebe a entidade e os campos completos.
    let estruturaEditando = $state<RegistroEstrutura | null>(null);
    // Fluxo de enquetes: tipo, modelo e enquete, no mesmo drawer.
    let enqueteAberta = $state(false);
    // Etapa do drawer de enquete (Tipo, Modelo ou Enquete): define a lista de Cadastrados.
    let etapaEnquete = $state<EntidadeEnquete>('tipo');
    // Passo da estrutura (Setor, Cargo ou Vínculo): define qual lista aparece em Cadastrados.
    let passoEstrutura = $state<Passo>('setor');

    // Sidebar de ícones (§12): cada item tem nome em aria-label e tooltip em data-dica.
    type Secao = 'novo' | 'cadastrados' | 'upload';
    let secaoAtiva = $state<Secao>('novo');
    const itensMenu: { valor: Secao; rotulo: string }[] = [
        { valor: 'novo', rotulo: 'Novo' },
        { valor: 'cadastrados', rotulo: 'Cadastrados' },
        { valor: 'upload', rotulo: 'Upload em massa' },
    ];

    // Etapas de cada fluxo: o shell do drawer é a fonte única, para persistirem
    // em Novo, Cadastrados e Upload em massa (AGENTS.md §12 e §13).
    const passosGrupos: ItemPasso[] = [
        { valor: 'grupo', rotulo: 'Grupo' },
        { valor: 'turma', rotulo: 'Turma' },
        { valor: 'subturma', rotulo: 'Subturma' },
    ];
    const passosEstrutura: ItemPasso[] = [
        { valor: 'setor', rotulo: 'Setor' },
        { valor: 'cargo', rotulo: 'Cargo' },
        { valor: 'vinculo', rotulo: 'Vínculo' },
    ];
    const passosEnquete: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo' },
        { valor: 'modelo', rotulo: 'Modelo' },
        { valor: 'enquete', rotulo: 'Enquete' },
    ];

    let fluxo = $derived(enqueteAberta ? 'enquete' : estruturaAberta ? 'estrutura' : 'grupos');
    let passos = $derived(
        fluxo === 'enquete' ? passosEnquete : fluxo === 'estrutura' ? passosEstrutura : passosGrupos,
    );
    let passoAtual = $derived(
        fluxo === 'enquete' ? etapaEnquete : fluxo === 'estrutura' ? passoEstrutura : tipoAtivo,
    );
    let indicePasso = $derived(passos.findIndex((p) => p.valor === passoAtual));
    let rotuloEtapas = $derived(
        fluxo === 'enquete' ? 'Etapas da enquete' : fluxo === 'estrutura' ? 'Etapas da estrutura' : 'Tipo de cadastro',
    );

    /** Abre o drawer e move o foco para o painel depois do render. O modo (grupos ou estrutura) é definido aqui, a cada abertura. */
    async function abrir(evento: MouseEvent, modo: 'grupos' | 'estrutura' | 'enquete' = 'grupos'): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        estruturaAberta = modo === 'estrutura';
        enqueteAberta = modo === 'enquete';
        estruturaEditando = null;
        drawerAberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha o drawer e devolve o foco ao gatilho. */
    async function fechar(): Promise<void> {
        // O detalhe vive dentro do drawer: fecha junto e não deixa o flag preso (AGENTS.md §12).
        detalheAberto = false;
        drawerAberto = false;
        estruturaAberta = false;
        enqueteAberta = false;
        estruturaEditando = null;
        await tick();
        gatilho?.focus();
    }

    /** O detalhe é a camada de cima do drawer; o App só precisa saber para não bloquear. */
    function aoDetalheMudar(aberto: boolean): void {
        detalheAberto = aberto;
    }

    /**
     * Esc em camadas (§17): primeiro o <dialog> de confirmação (nativo), depois o
     * detalhe e por último o drawer. O detalhe trata o próprio Esc; aqui só fechamos
     * o drawer quando nenhuma camada acima está aberta.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || !drawerAberto) return;
        if (document.querySelector('dialog[open]')) return;
        if (detalheAberto) return;
        void fechar();
    }

    function salvo(): void {
        registroEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', 'Cadastro salvo.');
    }

    /** Abre o registro na aba Novo, no tipo dele, com os vínculos carregados pelo formulário. */
    function editar(registro: Registro, tipo: TipoCadastro): void {
        tipoAtivo = tipo;
        registroEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    /** Sai da edição sem gravar: limpa o registro e volta ao cadastro novo. */
    function cancelarEdicao(): void {
        registroEditando = null;
    }

    /** Abre setor, cargo ou vínculo na etapa correspondente do formulário. */
    function editarEstrutura(entidade: EntidadeEstrutura, registro: ItemEstrutura | VinculoEstrutura): void {
        passoEstrutura = entidade;
        estruturaEditando = entidade === 'vinculo'
            ? { entidade: 'vinculo', vinculo: registro as VinculoEstrutura }
            : { entidade, item: registro as ItemEstrutura };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoEstrutura(): void {
        estruturaEditando = null;
    }

    /** Salvar a estrutura limpa a edição e recarrega as listas. */
    function salvoEstrutura(mensagem: string): void {
        estruturaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Troca a etapa ativa sem mudar a seção (Novo, Cadastrados ou Upload). */
    function irParaPasso(valor: PassoFluxo): void {
        if (fluxo === 'enquete') {
            etapaEnquete = valor as EntidadeEnquete;
        } else if (fluxo === 'estrutura') {
            if (valor !== passoEstrutura) {
                estruturaEditando = null;
            }
            passoEstrutura = valor as Passo;
        } else {
            tipoAtivo = valor as TipoCadastro;
        }
    }

    function proximo(): void {
        const alvo = passos[indicePasso + 1];
        if (alvo && indicePasso >= 0) irParaPasso(alvo.valor);
    }

    function voltar(): void {
        const alvo = passos[indicePasso - 1];
        if (alvo && indicePasso > 0) irParaPasso(alvo.valor);
    }

    function erro(mensagem: string): void {
        toasts?.mostrar('error', mensagem);
    }

    function sucesso(mensagem: string): void {
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-app">
    <div class="sys-card-atalho gs-atalhos">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'grupos')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none" />
            </svg>
            <span>Novos grupos e turmas</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'estrutura')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none" />
            </svg>
            <span>Nova estrutura organizacional</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'enquete')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none" />
            </svg>
            <span>Nova enquete</span>
        </button>
    </div>

    <ToastStack bind:this={toasts} />
</div>

{#if drawerAberto}
    {#if !detalheAberto}
        <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    {/if}
    <div class="sys-drawer" role="dialog" aria-modal={detalheAberto ? 'false' : 'true'} aria-labelledby="gs-drawer-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-drawer-titulo">{enqueteAberta ? 'Nova enquete' : estruturaAberta ? 'Nova estrutura organizacional' : 'Novos grupos e turmas'}</h2>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-drawer-corpo">
            <nav class="gs-menu" aria-label="Seções do cadastro">
                {#each itensMenu as item (item.valor)}
                    <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                        class:gs-menu-ativo={secaoAtiva === item.valor}
                        aria-label={item.rotulo} data-dica={item.rotulo}
                        aria-current={secaoAtiva === item.valor ? 'page' : undefined}
                        onclick={() => (secaoAtiva = item.valor)}>
                        {#if item.valor === 'novo'}
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14" /></svg>
                        {:else if item.valor === 'cadastrados'}
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01" /></svg>
                        {:else}
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 16V4M7 9l5-5 5 5M5 20h14" /></svg>
                        {/if}
                    </button>
                {/each}
            </nav>

            <div class="gs-conteudo">
                <div class="gs-passos">
                    <ul class="sys-steps gs-steps gs-tipos" aria-label={rotuloEtapas}>
                        {#each passos as p (p.valor)}
                            <li class="sys-step" class:sys-step-primary={passos.indexOf(p) <= indicePasso}>
                                <button type="button" class="gs-step-btn"
                                    aria-current={passoAtual === p.valor ? 'step' : undefined}
                                    onclick={() => irParaPasso(p.valor)}>
                                    {p.rotulo}
                                </button>
                            </li>
                        {/each}
                    </ul>

                    <div class="gs-nav-passos">
                        {#if indicePasso > 0}
                            <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                        {/if}
                        {#if indicePasso >= 0 && indicePasso < passos.length - 1}
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>Próximo</button>
                        {/if}
                    </div>
                </div>

                {#if enqueteAberta && secaoAtiva === 'novo'}
                    <EnquetesForm {config} aoSalvo={sucesso} bind:entidade={etapaEnquete} />
                {:else if estruturaAberta && secaoAtiva === 'novo'}
                    <EstruturaForm {config} aoSalvo={salvoEstrutura} bind:passo={passoEstrutura}
                        registro={estruturaEditando} aoCancelar={cancelarEdicaoEstrutura} />
                {:else if secaoAtiva === 'novo'}
                    <FormularioCadastro {config} aoSalvo={salvo} aoCancelar={cancelarEdicao} bind:tipoAtivo registro={registroEditando} />
                {:else if secaoAtiva === 'cadastrados' && enqueteAberta && etapaEnquete === 'tipo'}
                    <ListaTiposEnquete {config} versao={versaoCadastros} />
                {:else if secaoAtiva === 'cadastrados' && enqueteAberta && etapaEnquete === 'modelo'}
                    <ListaModelosEnquete {config} versao={versaoCadastros} />
                {:else if secaoAtiva === 'cadastrados' && enqueteAberta && etapaEnquete === 'enquete'}
                    <ListaEnquetes {config} versao={versaoCadastros} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta && passoEstrutura === 'cargo'}
                    <ListaCargos {config} versao={versaoCadastros} aoEditar={(item) => editarEstrutura('cargo', item)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalheMudar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta && passoEstrutura === 'setor'}
                    <ListaSetores {config} versao={versaoCadastros} aoEditar={(item) => editarEstrutura('setor', item)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalheMudar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta && passoEstrutura === 'vinculo'}
                    <ListaVinculos {config} versao={versaoCadastros} aoEditar={(vinculo) => editarEstrutura('vinculo', vinculo)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalheMudar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta}
                    <p class="sys-vazio">Nada para listar neste passo.</p>
                {:else if secaoAtiva === 'cadastrados'}
                    <ListaCadastrados {config} tipo={tipoAtivo} aoEditar={(r) => editar(r, tipoAtivo)} aoErro={erro} aoSucesso={sucesso} versao={versaoCadastros} {aoDetalheMudar} />
                {:else}
                    <UploadMassa {config} tipo={tipoAtivo} aoImportado={sucesso} />
                {/if}
            </div>
        </div>
    </div>
{/if}

<style>
    .gs-app {
        display: grid;
        gap: 1rem;
    }
    /* Espaço entre os dois botões quadrados, que antes ficavam colados. */
    .gs-atalhos {
        display: flex;
        flex-wrap: wrap;
        gap: 1.25rem;
    }
</style>
