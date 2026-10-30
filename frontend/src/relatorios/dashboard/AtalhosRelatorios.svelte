<script lang="ts">
    /**
     * Atalhos do Dashboard: os relatórios detalhados por modalidade, no padrão
     * de cartão do kit. Análise e Arquivo saíram do Dashboard (ficam na sidebar
     * do Relatório detalhado e na Caixa).
     *
     * Os cartões abrem o relatório na própria página (callback), sem
     * `?modo=...`: a recarga levava a página ao topo ao abrir o relatório. Sem o
     * callback, o cartão continua sendo link para o `?modo=...` da modalidade.
     */
    type Modo = 'enquete' | 'informe' | 'publicacao' | 'lista_presenca' | 'programacao' | 'curso';

    let {
        relatoriosUrl,
        kpis,
        aoAbrirRelatorio,
    }: {
        relatoriosUrl: string;
        kpis: { enquetesAtivas: number; informesAndamento: number; publicacoes: number; listas: number; programacoes: number; cursosVinculados: number };
        /** Abre o relatório da modalidade no painel, sem trocar de página. */
        aoAbrirRelatorio?: (evento: MouseEvent, modo: Modo) => void;
    } = $props();

    interface Atalho {
        modo: Modo;
        titulo: string;
        subtitulo: string;
        total: number;
        unidade: string;
    }

    let atalhos: Atalho[] = $derived([
        { modo: 'enquete', titulo: 'Enquetes', subtitulo: 'Taxa e distribuição por pergunta', total: kpis.enquetesAtivas, unidade: 'ativas' },
        { modo: 'informe', titulo: 'Informes', subtitulo: 'Fluxo e anexos', total: kpis.informesAndamento, unidade: 'em fluxo' },
        { modo: 'publicacao', titulo: 'Publicações', subtitulo: 'Texto e campos da modalidade', total: kpis.publicacoes, unidade: 'no período' },
        { modo: 'lista_presenca', titulo: 'Listas de presença', subtitulo: 'Presentes e ausentes', total: kpis.listas, unidade: 'no período' },
        { modo: 'programacao', titulo: 'Programação', subtitulo: 'Dias, eventos e unidades', total: kpis.programacoes, unidade: 'no período' },
        { modo: 'curso', titulo: 'Cursos', subtitulo: 'PPC, currículo e unidades', total: kpis.cursosVinculados, unidade: 'com vínculo' },
    ]);

    function url(modo: Modo): string {
        return `${relatoriosUrl}${relatoriosUrl.includes('?') ? '&' : '?'}modo=${modo}`;
    }
</script>

<section class="dash-atalhos" aria-labelledby="dash-atalhos-titulo">
    <h3 id="dash-atalhos-titulo" class="dash-secao-titulo">Relatórios detalhados</h3>
    <div class="dash-atalhos-grade">
        {#each atalhos as atalho (atalho.modo)}
            <svelte:element this={aoAbrirRelatorio ? 'button' : 'a'} class="sys-card dash-atalho"
                type={aoAbrirRelatorio ? 'button' : undefined}
                role={aoAbrirRelatorio ? 'button' : undefined}
                href={aoAbrirRelatorio ? undefined : url(atalho.modo)}
                aria-haspopup={aoAbrirRelatorio ? 'dialog' : undefined}
                onclick={aoAbrirRelatorio
                    ? (evento: MouseEvent) => aoAbrirRelatorio(evento, atalho.modo)
                    : undefined}>
                <span class="dash-atalho-icone" aria-hidden="true">
                    {#if atalho.modo === 'enquete'}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"><path d="M5 21v-6" /><path d="M12 21V3" /><path d="M19 21V9" /></svg>
                    {:else if atalho.modo === 'informe'}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"><path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8l6 6v12a2 2 0 0 1-2 2z" /><path d="M14 2v6h6" /><path d="M8 13h8" /><path d="M8 17h8" /></svg>
                    {:else if atalho.modo === 'publicacao'}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"><path d="M3 5h18" /><path d="M3 12h18" /><path d="M3 19h12" /></svg>
                    {:else if atalho.modo === 'lista_presenca'}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4" /><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" /></svg>
                    {:else if atalho.modo === 'programacao'}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" /><path d="M16 2v4" /><path d="M8 2v4" /><path d="M3 10h18" /></svg>
                    {:else}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"><path d="M22 10 12 5 2 10l10 5z" /><path d="M6 12v5c0 1 3 3 6 3s6-2 6-3v-5" /></svg>
                    {/if}
                </span>
                <span class="dash-atalho-titulo">{atalho.titulo}</span>
                <span class="sys-muted dash-atalho-subtitulo">{atalho.subtitulo}</span>
                <span class="dash-atalho-total">{atalho.total} <span class="sys-muted">{atalho.unidade}</span></span>
            </svelte:element>
        {/each}
    </div>
</section>

<style>
    .dash-secao-titulo {
        margin: 0 0 0.6rem;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .dash-atalhos-grade {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
        gap: 0.75rem;
    }

    .dash-atalho {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
        text-decoration: none;
        color: var(--sys-texto);
        border-bottom: 3px solid transparent;
        /* O mesmo cartão serve de link e de botão: o botão herda a tipografia. */
        font: inherit;
        text-align: left;
        cursor: pointer;
    }

    .dash-atalho:hover,
    .dash-atalho:focus-visible {
        border-bottom-color: var(--sys-acento);
        background: var(--sys-fundo-subtil);
    }

    .dash-atalho-icone {
        width: 1.5rem;
        height: 1.5rem;
        color: var(--sys-brand);
        margin-bottom: 0.2rem;
    }

    .dash-atalho-icone svg {
        width: 100%;
        height: 100%;
    }

    .dash-atalho-titulo {
        font-weight: 650;
    }

    .dash-atalho-subtitulo {
        font-size: 0.78rem;
    }

    .dash-atalho-total {
        margin-top: 0.35rem;
        font-size: 0.8rem;
        font-weight: 650;
    }
</style>
