<script lang="ts">
    import type { ConfigApp } from '../lib/mount';
    import ListaItensEstrutura from './ListaItensEstrutura.svelte';
    import type { DadosDetalhe, ItemEstrutura } from '../lib/types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (item: ItemEstrutura) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();
</script>

<ListaItensEstrutura {config} {versao} entidade="ocupacao" rotulo="Ocupação"
    {aoEditar} {aoErro} {aoSucesso} {aoDetalhar} />
