<script lang="ts">
    /**
     * Selo "Nova" (laranja) do que mudou no formulário desde a última visita do
     * usuário (§11): campos, itens de check-list e informações acrescentadas. O
     * mesmo desenho do selo "Nova informação" da Caixa (`gs-selo-nova-informacao`).
     */
    import Selo from './ui/Selo.svelte';
</script>

<Selo tom="aviso" tamanho="sm" classe="gs-selo-nova-informacao"
    titulo="Alterado desde a sua última visualização do formulário.">Nova</Selo>
