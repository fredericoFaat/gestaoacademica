<script lang="ts">
    /**
     * Card do perfil de acesso (§15).
     *
     * Um usuário pode acumular perfis (gestor, docente, técnico acadêmico) e o
     * card mostra todos eles com o resumo do que cada um libera. Usado pela
     * Gestão, pela Caixa e pelo Relatório — a mesma regra de rótulo nos três.
     *
     * O card fica **acima do menu de seções** (Caixas / Gestão / Relatórios):
     * o menu é impresso pelo PHP fora do app, então o nó é movido para antes
     * dele por `antesDoMenu`.
     */
    import { antesDoMenu } from './portal';

    let { perfis = [] }: { perfis?: string[] } = $props();

    const ROTULOS_PERFIL: Record<string, string> = {
        gestor: 'Gestor',
        docente: 'Docente',
        tecnico: 'Técnico acadêmico',
        pedagogo: 'Pedagogo',
        psicopedagogo: 'Psicopedagogo',
        gestor_academico: 'Gestor acadêmico',
        discente: 'Discente',
    };
    const RESUMOS_PERFIL: Record<string, string> = {
        tecnico: 'Leitura do plugin: Gestão e Relatório conforme a matriz de Autorizações.',
    };

    // A API antiga devolve `comum` em configurações gravadas: o card mostra
    // Discente com o mesmo significado.
    const normalizar = (perfil: string): string => (perfil === 'comum' ? 'discente' : perfil);
    const lista = $derived((perfis.length > 0 ? perfis : ['discente']).map(normalizar));
    const rotulo = $derived(
        lista.map((perfil) => ROTULOS_PERFIL[perfil] ?? ROTULOS_PERFIL.discente).join(' + '),
    );
    const resumo = $derived(
        // O gestor não tem resumo no card: mostra só o perfil (§15).
        lista.includes('gestor')
            ? ''
            : lista.map((perfil) => RESUMOS_PERFIL[perfil] ?? '').filter(Boolean).join(' '),
    );
</script>

<section class="sys-cartao gs-perfil" aria-labelledby="gs-perfil-titulo" use:antesDoMenu>
    <div class="sys-cartao-corpo">
        <h2 class="sys-cartao-titulo" id="gs-perfil-titulo">Perfil de acesso: {rotulo}</h2>
        <!-- Gestor, docente e discente não têm resumo: o card mostra só o perfil. -->
        {#if resumo}
            <p class="sys-cartao-texto">{resumo}</p>
        {/if}
    </div>
</section>

<style>
    /* Resumo do perfil de acesso, acima do menu de seções. */
    .gs-perfil {
        margin-bottom: 1rem;
        /* Fundo azul-acinzentado do kit (`--sys-fundo-subtil`, #f4f7fb). */
        background: var(--sys-fundo-subtil);
    }
</style>
