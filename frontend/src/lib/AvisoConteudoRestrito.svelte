<script lang="ts">
    /**
     * Aviso único do **formulário com informações pessoais** (§11): quem não é a
     * pessoa que acompanha o fluxo nem dos perfis da modalidade recebe o registro
     * sem o conteúdo (campos, anexos, check-list, informações acrescentadas e
     * pareceres) — o servidor já tira esses dados; a tela só explica o vazio.
     */
    import Alerta from './ui/Alerta.svelte';
</script>

<Alerta tom="info" papel="status">
    <strong>Informações pessoais.</strong> O conteúdo deste formulário fica disponível somente para a
    pessoa que acompanha o fluxo e para os profissionais dos perfis da modalidade. Aqui aparecem apenas a
    identificação e o andamento do fluxo.
</Alerta>
