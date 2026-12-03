<script lang="ts">
    /**
     * Relatório geral (§1): unifica, em uma única tela no padrão Moderno dos itens
     * da Gestão (`gs-md-*` de `styles/theme.css`), o **Relatório discente** (que
     * inclui **Presença por discente** usando o mesmo seletor de discente) e os
     * relatórios de listas de presença (**Presença por dia (PDF)**, **Presença
     * por unidade didática** e **Presença por docente designado**), mais o
     * **Relatório de enquetes** (formulários do tipo Enquete, com filtro pela
     * modalidade de formulário) e a **Psicopedagogia** (formulários e enquetes
     * visíveis para o perfil Psicopedagogo).
     */
    import { tick } from 'svelte';
    import {
        BookOutline,
        CalendarWeekOutline,
        ChartMixedOutline,
        ClipboardListOutline,
        GraduationCapOutline,
        UserHeadsetOutline,
        UserOutline,
    } from 'flowbite-svelte-icons';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import HistoricoDiscente from './HistoricoDiscente.svelte';
    import RelatorioPdfListas from './paineis/RelatorioPdfListas.svelte';
    import RelatorioUnidadeListas from './paineis/RelatorioUnidadeListas.svelte';
    import RelatorioEnquetesFormulario from './paineis/RelatorioEnquetesFormulario.svelte';
    import RelatorioPsicopedagogia from './paineis/RelatorioPsicopedagogia.svelte';
    import type { CursoListas, FiltroPdfListas, ResumoInforme, ResumoLista } from './tipos';

    let {
        config,
        podeGerir = false,
        mostrarDiagnostico = false,
        cursos,
        listas,
        enquetes = [],
        formularios = [],
        gerandoPdf = false,
        erroImpressao = '',
        aoGerarPdf,
    }: {
        config: ConfigApp;
        podeGerir?: boolean;
        mostrarDiagnostico?: boolean;
        cursos: CursoListas[];
        listas: ResumoLista[];
        /** Formulários do tipo Enquete (linhas do relatório de formulários). */
        enquetes?: ResumoInforme[];
        /** Todas as linhas do relatório de formulários (a Psicopedagogia recorta pelo perfil). */
        formularios?: ResumoInforme[];
        gerandoPdf?: boolean;
        erroImpressao?: string;
        aoGerarPdf: (listas: ResumoLista[], filtro: FiltroPdfListas) => void;
    } = $props();

    type VisaoGeral = 'discente' | 'dia' | 'unidade' | 'docente' | 'enquetes' | 'psicopedagogia';

    const VISOES: { chave: VisaoGeral; rotulo: string }[] = [
        { chave: 'discente', rotulo: 'Relatório discente' },
        { chave: 'dia', rotulo: 'Presença por dia (PDF)' },
        { chave: 'unidade', rotulo: 'Presença por unidade didática' },
        { chave: 'docente', rotulo: 'Presença por docente designado' },
        { chave: 'enquetes', rotulo: 'Relatório de enquetes' },
        { chave: 'psicopedagogia', rotulo: 'Psicopedagogia' },
    ];

    let visao = $state<VisaoGeral>('discente');
    let botoesVisao = $state<HTMLButtonElement[]>([]);

    let visaoAtual = $derived(VISOES.find((item) => item.chave === visao) ?? VISOES[0]);

    /** Abas com setas, Home e End (padrão WAI-ARIA de tablist da Gestão, §17). */
    async function teclarVisao(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = VISOES.length;
        const proximo = evento.key === 'ArrowRight' ? (indice + 1) % total
            : evento.key === 'ArrowLeft' ? (indice - 1 + total) % total
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? total - 1 : -1;
        if (proximo < 0) return;
        evento.preventDefault();
        visao = VISOES[proximo].chave;
        await tick();
        botoesVisao[proximo]?.focus();
    }
</script>

<section class="gs-painel-relatorio" aria-label="Relatório geral">
    <div class="gs-conteudo gs-relatorio">
        <div class="gs-md gs-rg">
            <header class="gs-md-cabecalho">
                <span class="gs-md-cabecalho-icone" aria-hidden="true"><ChartMixedOutline /></span>
                <div class="gs-md-cabecalho-texto">
                    <span class="gs-md-sobrelinha">Relatórios · Relatório geral</span>
                    <h3 id="gs-rg-titulo">Relatório geral · {visaoAtual.rotulo}</h3>
                </div>
                {#if cursos.length > 0 || listas.length > 0}
                    <span class="gs-md-contagens">
                        {#if cursos.length > 0}
                            <span class="gs-md-contagem">
                                {cursos.length} {cursos.length === 1 ? 'curso' : 'cursos'}
                            </span>
                        {/if}
                        {#if listas.length > 0}
                            <span class="gs-md-contagem">
                                {listas.length} {listas.length === 1 ? 'lista' : 'listas'}
                            </span>
                        {/if}
                    </span>
                {/if}
            </header>

            <div class="gs-rg-barra">
                <span class="gs-md-secao gs-rg-barra-titulo" id="gs-rg-visoes-rotulo">Tipo de relatório</span>
                <div class="gs-md-abas" role="tablist" aria-labelledby="gs-rg-visoes-rotulo">
                    {#each VISOES as item, indice (item.chave)}
                        <button type="button" role="tab" id={`gs-rg-aba-${item.chave}`}
                            aria-controls={`gs-rg-painel-${item.chave}`}
                            aria-selected={visao === item.chave}
                            tabindex={visao === item.chave ? 0 : -1}
                            class="gs-md-aba"
                            bind:this={botoesVisao[indice]}
                            onclick={() => (visao = item.chave)}
                            onkeydown={(evento) => teclarVisao(evento, indice)}>
                            {#if item.chave === 'discente'}
                                <GraduationCapOutline />
                            {:else if item.chave === 'dia'}
                                <CalendarWeekOutline />
                            {:else if item.chave === 'unidade'}
                                <BookOutline />
                            {:else if item.chave === 'enquetes'}
                                <ClipboardListOutline />
                            {:else if item.chave === 'psicopedagogia'}
                                <UserHeadsetOutline />
                            {:else}
                                <UserOutline />
                            {/if}
                            <span>{item.rotulo}</span>
                        </button>
                    {/each}
                </div>
            </div>

            {#if erroImpressao}
                <div class="gs-md-avisos">
                    <Alerta tom="erro" papel="alert">{erroImpressao}</Alerta>
                </div>
            {/if}

            <div role="tabpanel" id={`gs-rg-painel-${visao}`} aria-labelledby={`gs-rg-aba-${visao}`}>
                {#if visao === 'discente'}
                    <HistoricoDiscente {config} {podeGerir} {mostrarDiagnostico} naPagina embutido />
                {:else if visao === 'dia'}
                    <RelatorioPdfListas {cursos} {listas} gerando={gerandoPdf} aoGerar={aoGerarPdf} />
                {:else if visao === 'unidade'}
                    <RelatorioUnidadeListas {config} {cursos} />
                {:else if visao === 'enquetes'}
                    <RelatorioEnquetesFormulario {enquetes} />
                {:else if visao === 'psicopedagogia'}
                    <RelatorioPsicopedagogia informes={formularios} />
                {:else}
                    {#key 'docente'}
                        <RelatorioUnidadeListas {config} {cursos} modo="docente" />
                    {/key}
                {/if}
            </div>
        </div>
    </div>
</section>

<style>
    .gs-rg-barra {
        display: grid;
        gap: 0.5rem;
        padding: 0.75rem 1.25rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 1px solid var(--color-base-300);
    }

    .gs-rg-barra-titulo {
        padding: 0;
    }
</style>
