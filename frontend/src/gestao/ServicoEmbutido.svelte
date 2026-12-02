<script lang="ts">
    import { tick, untrack } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import type { Metodologia } from '../lib/types';
    import ToastStack from '../lib/ToastStack.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import DetalheMetodologia from './DetalheMetodologia.svelte';
    import DiarioForm from './DiarioForm.svelte';
    import ListaPresencaForm from './ListaPresencaForm.svelte';
    import PlanoAprendizagem from './PlanoAprendizagem.svelte';
    import RotinaForm from './RotinaForm.svelte';

    // Diário de aprendizagem / nova lista de presença embutidos
    // (`embutido.php?fluxo=diario|listapresenca&eventoid=N`): o formato de curso
    // Moderno abre esta página em um iframe, no modal sobre a programação. Só o
    // card do serviço, com o evento já escolhido; o resto da Gestão fica de fora.
    // `embutido.php?fluxo=plano&unidadeid=N`: o Cronograma de aprendizagem na unidade
    // didática do curso do Moodle (botões "Editar cronograma de aprendizagem" e, para o
    // discente, "Cronograma de aprendizagem" do formato).
    let { config }: { config: ConfigApp } = $props();

    // `rotina`: novo diário de rotina do dia de instruções do Cronograma de aprendizagem
    // (`embutido.php?fluxo=rotina&eventoid=N`: o curso da agenda e o dia do evento).
    type Fluxo = 'diario' | 'listapresenca' | 'plano' | 'rotina';
    type EventoInicial = { eventoid: number; agendaid: number; data: string };
    let fluxo = $derived(config.embutido as Fluxo);
    let permitido = $derived(Boolean(config.permitido));
    let podeVer = $derived(config.podeVer !== false);
    let rotulo = $derived(fluxo === 'diario' ? 'diário de aprendizagem'
        : fluxo === 'plano' ? 'cronograma de aprendizagem'
            : fluxo === 'rotina' ? 'diário de rotina' : 'lista de presença');
    // Unidade didática pedida pelo formato: o plano abre nela, no modo Edição.
    const unidadeInicial = untrack(() => Number((config.abrir as { unidadeid?: number } | null | undefined)?.unidadeid ?? 0));
    // Consumido uma vez pelo formulário (aoEventoInicial).
    let eventoInicial = $state<EventoInicial | null>(untrack(() => {
        const pedido = config.abrir as EventoInicial | null | undefined;
        return pedido && fluxo !== 'plano'
            ? { eventoid: Number(pedido.eventoid), agendaid: Number(pedido.agendaid), data: String(pedido.data) }
            : null;
    }));

    // Nova lista de presença / novo diário abertos pelo modal do Cronograma de aprendizagem
    // (`plano/ServicoDoEvento.svelte`, `&origem=plano`): o modal já tem o título.
    const doPlano = new URLSearchParams(window.location.search).get('origem') === 'plano';

    let toasts: ReturnType<typeof ToastStack> | undefined = $state();
    // Versão das listas do formulário: salvar as recarrega.
    let versao = $state(0);

    // Detalhe da metodologia do diário: dentro do <dialog> do formulário enquanto
    // ele está aberto (top layer, §21), fora dele quando fechado — como no App.
    type AlvoMetodologia = { registro: Pick<Metodologia, 'id' | 'title'>; gatilho: HTMLElement };
    let detalheMetodologia = $state<AlvoMetodologia | null>(null);
    let diarioModalAberto = $state(false);

    async function fecharDetalheMetodologia(): Promise<void> {
        const alvo = detalheMetodologia?.gatilho ?? null;
        detalheMetodologia = null;
        await tick();
        if (alvo?.isConnected) alvo.focus();
    }

    // Mensagens para a página que embute (mesma origem): salvo e pedido de fechar.
    function avisarPai(tipo: 'salvo' | 'fechar', mensagem = ''): void {
        if (window.parent === window) return;
        window.parent.postMessage({ origem: 'local_gestaoacademica', fluxo, tipo, mensagem },
            window.location.origin);
    }

    function salvo(mensagem: string): void {
        versao++;
        toasts?.mostrar('success', mensagem);
        avisarPai('salvo', mensagem);
    }

    function erro(mensagem: string): void {
        toasts?.mostrar('error', mensagem);
    }

    // Esc dentro do iframe não chega ao <dialog> da página que embute: repassa o
    // pedido de fechar, salvo quando um diálogo ou o detalhe do formulário está aberto.
    function teclado(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || evento.defaultPrevented) return;
        if (document.querySelector('dialog[open]') || detalheMetodologia) return;
        avisarPai('fechar');
    }
</script>

<svelte:window onkeydown={teclado} />

<div class="gs-app gs-embutido" class:gs-embutido-plano={fluxo === 'plano' || doPlano}>
    {#if !permitido}
        <Alerta tom="erro" papel="alert">Seu perfil não tem acesso a {rotulo}.</Alerta>
    {:else if fluxo === 'plano'}
        <PlanoAprendizagem {config} unidadeinicial={unidadeInicial} aoErro={erro}
            aoSucesso={(mensagem) => { toasts?.mostrar('success', mensagem); avisarPai('salvo', mensagem); }} />
    {:else if fluxo === 'rotina'}
        <RotinaForm {config} aoSalvo={salvo} aoErro={erro}
            diaInicial={eventoInicial ? { agendaid: eventoInicial.agendaid, data: eventoInicial.data } : null} />
    {:else if fluxo === 'diario'}
        <DiarioForm {config} aoSalvo={salvo} {eventoInicial}
            aoEventoInicial={() => (eventoInicial = null)}
            aoDetalharMetodologia={podeVer
                ? (registro, gatilho) => (detalheMetodologia = { registro, gatilho })
                : undefined}
            aoModal={(aberto) => (diarioModalAberto = aberto)}>
            {#snippet detalhe()}
                {#if detalheMetodologia}
                    <DetalheMetodologia {config} registro={detalheMetodologia.registro}
                        aoFechar={fecharDetalheMetodologia} />
                {/if}
            {/snippet}
        </DiarioForm>
    {:else}
        <ListaPresencaForm {config} aoSalvo={salvo} {eventoInicial}
            aoEventoInicial={() => (eventoInicial = null)} />
    {/if}
</div>
{#if detalheMetodologia && !diarioModalAberto}
    <DetalheMetodologia {config} registro={detalheMetodologia.registro} aoFechar={fecharDetalheMetodologia} />
{/if}
<ToastStack bind:this={toasts} />

<style>
    .gs-embutido {
        padding: 1rem;
    }
    /* Cronograma de aprendizagem no modal da página do curso: o modal já traz o título,
       então o cabeçalho do painel do serviço sai (o h3 continua nomeando a seção). */
    .gs-embutido-plano :global(.gs-md-cabecalho) {
        display: none;
    }
    /* Aberto pelo modal do Cronograma de aprendizagem: o novo diário de aprendizagem e o
       novo diário de rotina têm o mesmo tamanho do modal da nova lista de presença
       (.gs-modal-lista + .sys-caixa-dialogo). */
    .gs-embutido-plano :global(.sys-caixa-dialogo.gs-modal-diario),
    .gs-embutido-plano :global(.sys-caixa-dialogo.gs-modal-rotina) {
        width: min(95vw, calc(100vw - 2rem));
        max-height: calc(100vh - 2rem);
    }
</style>
