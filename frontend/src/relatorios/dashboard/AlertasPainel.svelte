<script lang="ts">
    /**
     * Alertas do painel.
     *
     * O servidor manda o alerta estruturado (`chave` + valores) e o texto fica
     * aqui, junto dos demais rótulos da tela — nada de string de UI no PHP.
     */
    import type { Alerta } from './types';

    let { alertas }: { alertas: Alerta[] } = $props();

    interface TextoAlerta {
        titulo: string;
        descricao: string;
    }

    function texto(alerta: Alerta): TextoAlerta {
        const plural = alerta.valor === 1 ? '' : 's';
        switch (alerta.chave) {
            case 'enquete_taxa':
                return {
                    titulo: `Enquete${plural} com taxa de resposta baixa`,
                    descricao: `${alerta.valor} enquete${plural} aberta${plural} abaixo de 30%`
                        + (alerta.referencia ? ` · menor: ${alerta.referencia} (${alerta.taxa}%)` : ''),
                };
            case 'fluxo_parado':
                return {
                    titulo: `Fluxo${plural} parado${plural} na etapa`,
                    descricao: `${alerta.valor} registro${plural} há ${alerta.dias} dias ou mais na mesma etapa`
                        + (alerta.referencia ? ` · ${alerta.referencia}` : ''),
                };
            case 'lista_ausencias':
                return {
                    titulo: `Lista${plural} com muitas ausências`,
                    descricao: `${alerta.valor} lista${plural} com ${alerta.percentual}% ou mais de ausências`
                        + (alerta.referencia ? ` · ${alerta.referencia}` : ''),
                };
            case 'curso_vinculo':
                return {
                    titulo: 'Cursos sem vínculo completo',
                    descricao: `${alerta.valor} curso${plural} com PPC, currículo, perfil ou turmas pendentes`,
                };
            default:
                return {
                    titulo: 'Programações sem dias no mês',
                    descricao: `${alerta.valor} programação${alerta.valor === 1 ? '' : 'ões'} sem nenhum dia no mês corrente`,
                };
        }
    }
</script>

<section class="sys-card" aria-labelledby="dash-alertas-titulo">
    <div class="sys-card-body">
        <h3 id="dash-alertas-titulo" class="dash-secao-titulo">Alertas</h3>
        {#if alertas.length}
            <ul class="dash-alertas">
                {#each alertas as alerta (alerta.chave)}
                    {@const textoalerta = texto(alerta)}
                    <li>
                        <span class="sys-badge dash-badge"
                            class:sys-badge-error={alerta.nivel === 'alto'}
                            class:sys-badge-warning={alerta.nivel === 'medio'}
                            class:sys-badge-ghost={alerta.nivel === 'baixo'}>
                            {alerta.nivel === 'alto' ? 'Alto' : alerta.nivel === 'medio' ? 'Médio' : 'Baixo'}
                        </span>
                        <div>
                            <p class="dash-alerta-titulo">{textoalerta.titulo}</p>
                            <p class="sys-muted dash-alerta-descricao">{textoalerta.descricao}</p>
                        </div>
                    </li>
                {/each}
            </ul>
        {:else}
            <p class="sys-muted dash-vazio">Nenhum alerta: os indicadores estão dentro do esperado.</p>
        {/if}
    </div>
</section>

<style>
    .dash-secao-titulo {
        margin: 0 0 0.6rem;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .dash-alertas {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .dash-alertas li {
        display: flex;
        align-items: flex-start;
        gap: 0.6rem;
    }

    .dash-badge {
        flex: none;
        margin-top: 0.1rem;
    }

    .dash-alerta-titulo {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .dash-alerta-descricao {
        margin: 0;
        font-size: 0.78rem;
    }

    .dash-vazio {
        margin: 0;
        font-size: 0.85rem;
    }
</style>
