<script lang="ts">
    import type { ConfigApp } from '../lib/mount';
    import ListaItensEstrutura from './ListaItensEstrutura.svelte';
    import type { ItemEstrutura } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalheMudar = undefined,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (item: ItemEstrutura) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalheMudar?: (aberto: boolean) => void;
    } = $props();
</script>

<ListaItensEstrutura {config} {versao} entidade="cargo" rotulo="Cargo"
    {aoEditar} {aoErro} {aoSucesso} {aoDetalheMudar} />
