<script lang="ts">
    /**
     * "Participantes do fluxo" do drawer de Detalhes (AGENTS.md §12).
     *
     * A lista é a mesma em Análise, Arquivo, Acompanhamento e Relatório: uma
     * linha por etapa, com o tipo, o responsável e se já foi concluída. Os nomes
     * respeitam `nomesvisiveis` — o backend já os remove de quem só respondeu.
     */
    import { SEM_DATA } from '../datas';

    type Etapa = {
        id: number;
        ordem: number;
        tipo: string;
        usuario?: string;
        userid?: number;
        situacao?: 'pendente' | 'concluida';
        timeconcluida?: number;
    };

    let {
        id,
        etapas,
        nomesvisiveis = true,
    }: {
        id: string;
        etapas: Etapa[];
        nomesvisiveis?: boolean;
    } = $props();

    function rotuloTipo(tipo: string): string {
        return tipo === 'analise' ? 'Análise' : tipo === 'arquivamento' ? 'Arquivamento' : tipo;
    }

    function nome(etapa: Etapa): string {
        if (!nomesvisiveis) return 'Responsável interno';
        return etapa.usuario || `Usuário #${etapa.userid ?? SEM_DATA}`;
    }
</script>

<section class="gs-detalhe-participantes" aria-labelledby={`${id}-titulo`}>
    <h3 id={`${id}-titulo`} class="sys-cartao-titulo">Participantes do fluxo</h3>
    {#if etapas.length === 0}
        <p class="sys-muted">Nenhuma etapa definida.</p>
    {:else}
        <ul class="gs-participantes">
            {#each etapas as etapa (etapa.id)}
                <li>
                    <span class="gs-participante-etapa">{etapa.ordem}. {rotuloTipo(etapa.tipo)}</span>
                    <span class="gs-participante-nome">{nome(etapa)}</span>
                    <span class="gs-participante-situacao">
                        {etapa.situacao === 'concluida' ? 'Concluída' : 'Pendente'}
                    </span>
                </li>
            {/each}
        </ul>
    {/if}
</section>

<style>
    .gs-detalhe-participantes {
        display: grid;
        gap: 0.4rem;
    }

    .gs-detalhe-participantes .sys-cartao-titulo {
        margin: 0;
    }

    .gs-participantes {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.35rem;
        font-size: 0.9rem;
    }

    .gs-participantes li {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.25rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.45rem 0.7rem;
    }

    .gs-participante-etapa {
        font-weight: 600;
    }

    .gs-participante-situacao {
        color: var(--sys-muted);
        font-size: 0.8rem;
    }
</style>
