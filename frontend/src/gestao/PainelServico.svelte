<script lang="ts">
    /**
     * Moldura dos serviços da Gestão (informe, aviso, enquete, lista de presença,
     * diário de instrução e diário de rotina) no padrão de UI do formato de curso
     * Moderno (gs-md-*, `gestao/app.css`), o mesmo do Novo grupo: painel de
     * cantos retos com cabeçalho azul-marinho (rótulo em caixa alta, título,
     * subtítulo opcional e o Voltar) e o formulário do serviço no corpo.
     *
     * Na página, registra o título no contexto do cabeçalho do fluxo
     * (`cabecalhoFluxo.ts`): o App deixa de imprimir o `sys-painel-cabecalho` e o
     * Voltar fica aqui.
     */
    import type { Snippet } from 'svelte';
    import { ArrowLeftOutline } from 'flowbite-svelte-icons';
    import { registrarTitulo, usarCabecalhoFluxo } from './cabecalhoFluxo';

    let {
        idTitulo,
        sobrelinha = 'Serviços',
        subtitulo = '',
        icone,
        titulo,
        children,
    }: {
        /** Id do h3 do cabeçalho: o formulário do serviço aponta o aria-labelledby para ele. */
        idTitulo: string;
        sobrelinha?: string;
        subtitulo?: string;
        icone: Snippet;
        titulo: Snippet;
        children: Snippet;
    } = $props();

    const cabecalhoFluxo = usarCabecalhoFluxo();
    $effect(() => registrarTitulo(cabecalhoFluxo, idTitulo));
</script>

<section class="gs-md" aria-labelledby={idTitulo}>
    <header class="gs-md-cabecalho">
        <span class="gs-md-cabecalho-icone" aria-hidden="true">{@render icone()}</span>
        <div class="gs-md-cabecalho-texto">
            <span class="gs-md-sobrelinha">{sobrelinha}</span>
            <h3 id={idTitulo}>{@render titulo()}</h3>
            {#if subtitulo}<p class="gs-md-subtitulo">{subtitulo}</p>{/if}
        </div>
        {#if cabecalhoFluxo?.voltar}
            <button type="button" class="gs-md-voltar" onclick={() => cabecalhoFluxo?.voltar?.()}>
                <ArrowLeftOutline /> Voltar
            </button>
        {/if}
    </header>
    <div class="sys-cartao-corpo gs-novo-corpo">
        {@render children()}
    </div>
</section>
