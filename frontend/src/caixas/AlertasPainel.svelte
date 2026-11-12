<script lang="ts">
    import { ChevronDownOutline } from 'flowbite-svelte-icons';
    import Selo from '../lib/ui/Selo.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import { paginar, totalPaginas } from '../lib/paginar';
    import { SEM_DATA } from '../lib/datas';
    /**
     * Alertas do painel, agora na Caixa.
     *
     * O servidor manda o alerta estruturado (`chave` + valores) e o texto fica
     * aqui, junto dos demais rótulos da tela — nada de string de UI no PHP. A
     * leitura continua sendo a do `dashboard_resumo`, por isso a carga só
     * acontece para quem tem acesso ao Dashboard (`config.podeAlertas`).
     */
    interface Alerta {
        chave: string;
        nivel: 'alto' | 'medio' | 'baixo';
        valor: number;
        referencia?: string;
        taxa?: number;
        dias?: number;
        percentual?: number;
    }

    /** Frequência de um discente numa unidade didática, contra a regra do projeto. */
    interface FrequenciaAlerta {
        userid: number;
        usuario: string;
        unidadeid: number;
        unidade: string;
        percentual: number;
        presencas: number;
        total: number;
        referencia: number;
        /** `abaixo` (< referência) ou `proxima` (até 5 pontos acima). */
        situacao?: 'abaixo' | 'proxima';
        /** `carga`: % da carga horária; `listas`: sem carga, por listas. */
        base?: 'carga' | 'listas';
        cargahoraria?: number;
        horasausentes?: number;
        cursos?: string[];
        turmas?: string[];
        subturmas?: string[];
    }

    let { alertas, frequencias = [] }: { alertas: Alerta[]; frequencias?: FrequenciaAlerta[] } = $props();

    // Os dois blocos do card paginam de 5 em 5, com estado próprio: a paginação
    // dos alertas não mexe na da frequência por unidade didática (§6).
    let paginaAlertas = $state(1);
    let paginaFrequencias = $state(1);
    let paginasAlertas = $derived(totalPaginas(alertas));
    let paginasFrequencias = $derived(totalPaginas(frequencias));
    let alertasVisiveis = $derived(paginar(alertas, paginaAlertas));
    let frequenciasVisiveis = $derived(paginar(frequencias, paginaFrequencias));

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

<section class="sys-cartao" aria-labelledby="gs-alertas-titulo">
    <!-- Acordeão: o mesmo desenho do card Avisos da Caixa — o título (com a
         contagem de alertas) é o resumo e o conteúdo abre/fecha no próprio card. -->
    <details class="gs-alertas-acordeao">
        <summary class="sys-cartao-corpo gs-alertas-resumo">
            <h2 id="gs-alertas-titulo" class="sys-cartao-titulo">
                Alertas
                {#if alertas.length}
                    <Selo tom="aviso" tamanho="sm">{alertas.length}</Selo>
                {/if}
            </h2>
            <ChevronDownOutline />
        </summary>
        <div class="sys-cartao-corpo gs-alertas-corpo">
            <!-- O texto de apoio do card saiu: o resumo já traz a contagem. -->
        {#if alertas.length}
            <ul class="gs-alertas">
                {#each alertasVisiveis as alerta (alerta.chave)}
                    {@const textoalerta = texto(alerta)}
                    <li>
                        <Selo tom={alerta.nivel === 'alto' ? 'erro' : alerta.nivel === 'medio' ? 'aviso' : 'neutro'}
                            classe="gs-alertas-selo">
                            {alerta.nivel === 'alto' ? 'Alto' : alerta.nivel === 'medio' ? 'Médio' : 'Baixo'}
                        </Selo>
                        <div>
                            <p class="gs-alertas-titulo">{textoalerta.titulo}</p>
                            <p class="sys-muted gs-alertas-descricao">{textoalerta.descricao}</p>
                        </div>
                    </li>
                {/each}
            </ul>
            <Paginacao pagina={Math.min(paginaAlertas, paginasAlertas)} paginas={paginasAlertas}
                rotulo="alertas" aoMudar={(nova) => (paginaAlertas = nova)} />
        {:else if !frequencias.length}
            <p class="sys-muted gs-alertas-vazio">
                Nenhum alerta: os indicadores estão dentro do esperado.
            </p>
        {/if}

        {#if frequencias.length}
            <!-- Regra de frequência do projeto pedagógico: presença até 5 pontos
                 acima da referência mantém o discente no card; ao ultrapassar, sai. -->
            <div class="gs-alertas-frequencia">
                <h3 class="gs-alertas-subtitulo">Frequência por unidade didática</h3>
                <ul class="gs-alertas">
                    {#each frequenciasVisiveis as linha (`${linha.userid}:${linha.unidadeid}`)}
                        <li>
                            <Selo tom={linha.percentual <= linha.referencia ? 'erro' : 'aviso'}
                                classe="gs-alertas-selo">
                                {linha.percentual}%
                            </Selo>
                            <div>
                                <p class="gs-alertas-titulo">
                                    {linha.usuario}
                                    <span class="sys-muted">
                                        · {linha.percentual < linha.referencia ? 'Abaixo da regra' : 'Próxima da regra'}
                                    </span>
                                </p>
                                <p class="sys-muted gs-alertas-descricao">
                                    Curso: {(linha.cursos ?? []).join(', ') || SEM_DATA}
                                    · Turma: {(linha.turmas ?? []).join(', ') || SEM_DATA}
                                    · Subturma: {(linha.subturmas ?? []).join(', ') || SEM_DATA}
                                </p>
                                <p class="sys-muted gs-alertas-descricao">
                                    Unidade didática: {linha.unidade} · presença {linha.percentual}%
                                    {linha.base === 'carga'
                                        ? `(${linha.horasausentes ?? 0} h de ausência em ${linha.cargahoraria ?? 0} h de carga horária)`
                                        : `(${linha.presencas} de ${linha.total} listas; unidade sem carga horária)`}
                                    · referência {linha.referencia}%
                                </p>
                            </div>
                        </li>
                    {/each}
                </ul>
                <Paginacao pagina={Math.min(paginaFrequencias, paginasFrequencias)}
                    paginas={paginasFrequencias} rotulo="frequência por unidade didática"
                    aoMudar={(nova) => (paginaFrequencias = nova)} />
            </div>
        {/if}
        </div>
    </details>
</section>

<style>
    .gs-alertas-resumo {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        list-style: none;
        cursor: pointer;
    }

    .gs-alertas-resumo::-webkit-details-marker {
        display: none;
    }

    .gs-alertas-resumo .sys-cartao-titulo {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        margin: 0;
    }

    .gs-alertas-resumo :global(svg) {
        flex: none;
        width: 1.1rem;
        height: 1.1rem;
        color: var(--sys-muted);
        transition: transform 0.15s ease;
    }

    .gs-alertas-acordeao[open] > .gs-alertas-resumo :global(svg) {
        transform: rotate(180deg);
    }

    .gs-alertas-corpo {
        padding-top: 0;
    }

    .gs-alertas {
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .gs-alertas li {
        display: flex;
        align-items: flex-start;
        gap: 0.6rem;
    }

    :global(.gs-alertas-selo) {
        flex: none;
        margin-top: 0.1rem;
    }

    .gs-alertas-titulo {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-alertas-descricao {
        margin: 0;
        font-size: 0.78rem;
    }

    .gs-alertas-vazio {
        margin: 0;
        font-size: 0.85rem;
    }

    .gs-alertas-frequencia {
        margin-top: 1rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--color-base-300);
    }

    .gs-alertas-subtitulo {
        margin: 0 0 0.6rem;
        font-size: 0.85rem;
        font-weight: 650;
        color: var(--sys-texto);
    }
</style>
