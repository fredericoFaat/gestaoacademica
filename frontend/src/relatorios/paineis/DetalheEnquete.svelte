<script lang="ts">
    /**
     * Card de detalhe da enquete (AGENTS.md §12).
     *
     * Abre na própria página, acima da lista: cabeçalho com o Título do
     * registro, a identificação em cards, os KPIs de resposta com o donut de
     * respondidos × pendentes e a barra da taxa. O conteúdo do fluxo —
     * mapa, perguntas, respostas, pareceres, movimentos e auditoria — continua
     * sendo o `DetalheFluxo` compartilhado, montado embutido, para o detalhe
     * não divergir da Análise, do Arquivo e da Caixa.
     */
    import type { Snippet } from 'svelte';
    import type { ConfigApp } from '../../lib/mount';
    import type { AuditoriaLinha } from '../../lib/auditoria';
    import { SEM_DATA, dataCurta, dataHora } from '../../lib/datas';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import type { Fatia } from '../../lib/graficos/types';
    import Selo from '../../lib/ui/Selo.svelte';
    import DetalheFluxo from '../../lib/detalhe/DetalheFluxo.svelte';
    import Kpi from './Kpi.svelte';
    import { classeTaxa } from '../comum';

    interface Distribuicao {
        rotulo: string;
        total: number;
        peso?: number;
    }

    interface PerguntaResultado {
        ordem: number;
        tipo: string;
        enunciado: string;
        alternativas: string[];
        total: number;
        distribuicao: Distribuicao[];
        textos: { resposta: string; respondente: string; timecreated: number }[];
        media: number | null;
    }

    interface Relatorio {
        enquete: {
            id: number;
            name: string;
            title: string;
            anonima: boolean;
            tipo: string;
            modalidade: string;
            datainicio: number;
            datafim: number;
            timecreated: number;
            arquivadaem: number;
            arquivada: boolean;
            criadopor?: string;
            subturmas?: string[];
        };
        estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
        perguntas: PerguntaResultado[];
        respostas?: {
            id: number;
            usuario: string;
            timecreated: number;
            itens: { ordem: number; tipo: string; enunciado: string; resposta: string }[];
        }[];
        pareceres: { usuario: string; parecer: string; timemodified: number }[];
        arquivadapor?: string;
        movimentos?: { id: number; origem: string | null; destino: string; timecreated: number }[];
    }

    let {
        config,
        relatorio,
        carregando = false,
        auditoria = null,
        carregandoAuditoria = false,
        acoes,
        rodape,
        aoFechar,
        elemento = $bindable(null),
        children,
    }: {
        config: ConfigApp;
        relatorio: Relatorio | null;
        carregando?: boolean;
        auditoria?: AuditoriaLinha[] | null;
        carregandoAuditoria?: boolean;
        acoes?: Snippet;
        rodape?: Snippet;
        aoFechar: () => void;
        /** O cartão, para a tela devolver o foco ao abrir o detalhe (§17). */
        elemento?: HTMLElement | null;
        /** Blocos da tela (impressão/PDF) depois do conteúdo do fluxo. */
        children?: Snippet;
    } = $props();

    let enquete = $derived(relatorio?.enquete ?? null);
    let estatisticas = $derived(relatorio?.estatisticas ?? null);

    /** Donut da taxa: respondidos em verde e pendentes em âmbar, do tema. */
    let fatiasResposta = $derived.by((): Fatia[] => {
        if (!estatisticas) {
            return [];
        }
        return [
            {
                id: 'respondidos',
                rotulo: 'Respondidos',
                total: estatisticas.respondidos,
                cor: 'var(--color-success)',
                detalhe: { Situação: 'Respondidos', Total: estatisticas.respondidos },
            },
            {
                id: 'pendentes',
                rotulo: 'Pendentes',
                total: estatisticas.pendentes,
                cor: 'var(--color-warning)',
                detalhe: { Situação: 'Pendentes', Total: estatisticas.pendentes },
            },
        ];
    });
</script>

{#snippet extras()}
    {#if relatorio}
        <p class="sys-muted det-criada">
            Criada em {dataHora(relatorio.enquete.timecreated)}
            {#if relatorio.enquete.datainicio || relatorio.enquete.datafim}
                · Janela {dataCurta(relatorio.enquete.datainicio)} a
                {dataCurta(relatorio.enquete.datafim)}
            {/if}
            {#if relatorio.enquete.arquivadaem}
                · Arquivada em {dataHora(relatorio.enquete.arquivadaem)}
            {/if}
        </p>

        <div class="det-resumo">
            <section class="gs-kpis det-kpis" aria-label="Indicadores da enquete">
                <Kpi rotulo="Encaminhados" nota="Destinatários dos grupos">
                    {relatorio.estatisticas.enviados}
                </Kpi>
                <Kpi rotulo="Respondidos" nota="Respostas registradas">
                    {relatorio.estatisticas.respondidos}
                </Kpi>
                <Kpi rotulo="Pendentes" nota="Ainda não responderam">
                    {relatorio.estatisticas.pendentes}
                </Kpi>
                <Kpi rotulo="Taxa de resposta" classeValor={classeTaxa(relatorio.estatisticas.taxa)}
                    nota="Respondidos ÷ encaminhados">
                    {relatorio.estatisticas.taxa}%
                </Kpi>
            </section>

            <div class="det-pizza" aria-label="Situação das respostas">
                <p class="det-pizza-titulo">Situação das respostas</p>
                <PieChart fatias={fatiasResposta}
                    centroTitulo={`${relatorio.estatisticas.taxa}%`} centroSubtitulo="taxa"
                    ariaLabel="Respondidos versus pendentes" />
            </div>
        </div>

        <div class="det-taxa">
            <span class="det-taxa-trilho" aria-hidden="true">
                <span class="det-taxa-barra"
                    style:width={`${Math.min(100, relatorio.estatisticas.taxa)}%`}></span>
            </span>
            <span class="sys-muted det-taxa-nota">
                {relatorio.estatisticas.respondidos} de {relatorio.estatisticas.enviados} responderam
            </span>
        </div>
    {/if}
{/snippet}

<section class="sys-cartao det-enquete" aria-labelledby="gs-relatorio-enquete-detalhe-titulo"
    tabindex="-1" bind:this={elemento}>
    <div class="sys-cartao-corpo">
        <div class="det-cabecalho">
            <div>
                <h3 id="gs-relatorio-enquete-detalhe-titulo" class="det-titulo">
                    {enquete?.title || enquete?.name || 'Detalhes da enquete'}
                </h3>
                {#if enquete}
                    <p class="sys-muted det-subtitulo">
                        Enquete · {enquete.modalidade || SEM_DATA}
                        {#if enquete.anonima}
                            <Selo tom="info" tamanho="sm">Anônima</Selo>
                        {/if}
                        {#if enquete.title && enquete.title !== enquete.name}
                            · {enquete.name}
                        {/if}
                    </p>
                {/if}
            </div>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                onclick={aoFechar}>Fechar</button>
        </div>

        <DetalheFluxo {config} resultado={relatorio}
            situacao={relatorio?.enquete.arquivada ? 'Arquivado' : 'Em andamento'}
            carregando={carregando}
            historico={relatorio ? {
                enquete: {
                    name: relatorio.enquete.name,
                    title: relatorio.enquete.title,
                    datainicio: relatorio.enquete.datainicio,
                    datafim: relatorio.enquete.datafim,
                    anonima: relatorio.enquete.anonima,
                    situacao: relatorio.enquete.arquivada ? 'encerrada' : 'aberta',
                },
                movimentos: relatorio.movimentos ?? [],
            } : null}
            auditoria={auditoria} carregandoAuditoria={carregandoAuditoria}
            {acoes} extras={extras} {rodape} embutido />

        {@render children?.()}
    </div>
</section>

<style>
    .det-enquete {
        margin-bottom: 0.9rem;
        border-radius: var(--sys-raio-card);
        overflow: hidden;
        /* Fundo suave dos cartões de apoio, como os demais detalhes do Relatório. */
        background: var(--sys-fundo-subtil);
    }

    /* Cabeçalho: Título do registro e Fechar, como o painel da página (§12). */
    .det-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.6rem;
        margin-bottom: 0.9rem;
    }

    .det-titulo {
        margin: 0;
        color: var(--sys-texto);
        font-size: 1.1rem;
        font-weight: 700;
    }

    .det-subtitulo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        margin: 0.2rem 0 0;
        font-size: 0.82rem;
    }

    .det-criada {
        margin: 0 0 0.75rem;
        font-size: 0.82rem;
    }

    /* KPIs à esquerda, donut da taxa à direita; empilha no mobile. */
    .det-resumo {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(14rem, 19rem);
        gap: 1rem;
        align-items: start;
        margin-bottom: 0.75rem;
    }

    .det-kpis {
        margin: 0;
    }

    .det-pizza {
        padding: 0.75rem 0.9rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-fundo-subtil);
    }

    .det-pizza-titulo {
        margin: 0 0 0.4rem;
        font-size: 0.82rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    /* Barra da taxa de resposta, na cor do acento do kit. */
    .det-taxa {
        display: grid;
        gap: 0.3rem;
        margin: 0 0 1rem;
    }

    .det-taxa-trilho {
        display: block;
        height: 8px;
        border-radius: 999px;
        overflow: hidden;
        background: var(--color-base-200);
    }

    .det-taxa-barra {
        display: block;
        height: 100%;
        border-radius: 999px;
        background: var(--sys-acento);
        transition: width 0.4s ease;
    }

    .det-taxa-nota {
        font-size: 0.8rem;
    }

    @media (prefers-reduced-motion: reduce) {
        .det-taxa-barra {
            transition: none;
        }
    }

    @media (max-width: 800px) {
        .det-resumo {
            grid-template-columns: 1fr;
        }
    }
</style>
