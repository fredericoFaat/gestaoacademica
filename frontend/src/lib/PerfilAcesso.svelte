<script lang="ts">
    /**
     * Card do perfil de acesso (§15).
     *
     * Um usuário pode acumular perfis (gestor, docente, técnico acadêmico) e o
     * card mostra todos eles com o resumo do que cada um libera. Usado pela
     * Gestão, pela Caixa e pelo Relatório — a mesma regra de rótulo nos três.
     */
    let { perfis = [] }: { perfis?: string[] } = $props();

    const ROTULOS_PERFIL: Record<string, string> = {
        gestor: 'Gestor',
        docente: 'Docente',
        tecnico: 'Técnico acadêmico',
        comum: 'Usuário comum',
    };
    const RESUMOS_PERFIL: Record<string, string> = {
        gestor: 'Acesso a todo o plugin: Gestão completa e todos os relatórios.',
        docente: 'Designação em vigor: Acesso ao informe, à lista de presença e ao diário de instrução; no Relatório, os relatórios por estudante.',
        tecnico: 'Leitura do plugin: Gestão e Relatório conforme a matriz de Autorizações.',
        comum: 'Cadastrado em turma: Acesso ao informe e o que a matriz liberar para o comum.',
    };

    const lista = $derived(perfis.length > 0 ? perfis : ['comum']);
    const rotulo = $derived(
        lista.map((perfil) => ROTULOS_PERFIL[perfil] ?? ROTULOS_PERFIL.comum).join(' + '),
    );
    const resumo = $derived(
        lista.includes('gestor')
            ? RESUMOS_PERFIL.gestor
            : lista.map((perfil) => RESUMOS_PERFIL[perfil] ?? '').filter(Boolean).join(' '),
    );
</script>

<section class="sys-cartao gs-perfil" aria-labelledby="gs-perfil-titulo">
    <div class="sys-cartao-corpo">
        <h2 class="sys-cartao-titulo" id="gs-perfil-titulo">Perfil de acesso: {rotulo}</h2>
        <p class="sys-cartao-texto">{resumo}</p>
    </div>
</section>

<style>
    /* Resumo do perfil de acesso, acima dos atalhos e das listas. */
    .gs-perfil {
        margin-bottom: 1rem;
    }
</style>
