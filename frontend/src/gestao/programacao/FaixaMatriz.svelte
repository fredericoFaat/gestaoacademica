<script lang="ts">
    /**
     * Faixa entre a barra superior e a semana: a modalidade de horário herdada
     * das agendas e o dia escolhido (o das ações), com as ações da tela à direita
     * (o Replicar da Programação). Compartilhada pela Programação, pela lista de
     * presença e pelo diário de aprendizagem.
     */
    import type { Snippet } from 'svelte';
    import { chaveDoDia } from '../../lib/calendario';
    import { dataCurta } from '../../lib/datas';

    let { modalidades, dia, children }: {
        /** Títulos das modalidades de horário herdadas (vazio = nenhuma). */
        modalidades: string[];
        /** Dia escolhido (`aaaa-mm-dd`). */
        dia: string;
        children?: Snippet;
    } = $props();
</script>

<div class="gs-prog-acoes">
    <p class="sys-muted">
        Modalidade de horário (herdada da agenda):
        <strong>{modalidades.length > 0 ? modalidades.join(', ') : 'nenhuma'}</strong>
        · Dia escolhido: <strong>{dataCurta(chaveDoDia(dia))}</strong>
    </p>
    {@render children?.()}
</div>

<style>
    .gs-prog-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        min-width: 0;
        padding-top: 0.6rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-prog-acoes p {
        margin: 0;
    }
</style>
