<script lang="ts">
    /**
     * Nova lista de presença / novo diário de aprendizagem de um evento, abertos
     * pelos botões do card do evento na Visualização do Cronograma de aprendizagem.
     *
     * Mostra `embutido.php?fluxo=listapresenca|diario&eventoid=N` (o card do serviço
     * com o evento já escolhido, layout `embedded`) em um iframe, num `<dialog>`
     * modal: funciona igual na página da Gestão e no Cronograma de aprendizagem embutido
     * no formato de curso Moderno, sem fechar o plano. As regras do evento
     * (designação, subturma, prazo, lista antes do diário) ficam no próprio
     * formulário. Gravar o diário avisa o plano (`lib/planoAlterado.ts`), que relê.
     *
     * Fecha no botão Fechar, no Esc (inclusive o Esc dentro do iframe, repassado
     * pela página embutida por `postMessage`).
     */
    import { onMount } from 'svelte';

    type FluxoDoEvento = 'diario' | 'listapresenca' | 'rotina';

    let { apiUrl, fluxo, eventoid, aoFechar }: {
        /** `config.apiUrl` (…/local/gestaoacademica/ajax/api.php): base do `embutido.php`. */
        apiUrl: string;
        fluxo: FluxoDoEvento;
        eventoid: number;
        aoFechar: () => void;
    } = $props();

    const TITULOS: Record<FluxoDoEvento, string> = {
        listapresenca: 'Nova lista de presença',
        diario: 'Novo diário de aprendizagem',
        rotina: 'Novo diário de rotina',
    };

    let dialogo: HTMLDialogElement | undefined = $state();
    let url = $derived.by(() => {
        const u = new URL('../embutido.php', new URL(apiUrl, window.location.href));
        u.searchParams.set('fluxo', fluxo);
        u.searchParams.set('eventoid', String(eventoid));
        // O <dialog> já traz o título: a página embutida esconde o cabeçalho do card.
        u.searchParams.set('origem', 'plano');
        return u.toString();
    });

    onMount(() => {
        dialogo?.showModal();
    });

    function mensagem(evento: MessageEvent): void {
        const dados = evento.data as { origem?: string; fluxo?: string; tipo?: string } | null;
        if (evento.origin !== window.location.origin || dados?.origem !== 'local_gestaoacademica'
            || dados.fluxo !== fluxo) {
            return;
        }
        if (dados.tipo === 'fechar') {
            aoFechar();
        }
    }
</script>

<svelte:window onmessage={mensagem} />

<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-modal-diario gs-servico-evento"
    aria-labelledby="gs-servico-evento-titulo"
    oncancel={(evento) => { evento.preventDefault(); aoFechar(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-servico-evento-titulo">{TITULOS[fluxo]}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <iframe src={url} title={TITULOS[fluxo]}></iframe>
</dialog>

<style>
    .gs-servico-evento {
        display: flex;
        flex-direction: column;
        width: calc((100vw - 1rem) * 0.98);
        max-width: none;
        height: calc((100dvh - 1rem) * 0.98);
        max-height: none;
    }
    .gs-servico-evento iframe {
        flex: 1;
        width: 100%;
        min-height: 0;
        border: 0;
    }
</style>
