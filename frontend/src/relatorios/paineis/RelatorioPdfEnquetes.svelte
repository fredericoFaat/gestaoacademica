<script lang="ts">
    /**
     * Card "Relatórios" do relatório de enquetes: multiseleção das enquetes (com
     * filtro pela modalidade e busca pelo Título, Selecionar todas/Limpar) e o
     * botão **Exportar em PDF**. O servidor soma as enquetes escolhidas por
     * modalidade — as mesmas perguntas — (`relatorio_enquetes_agregado`) e o
     * documento (`FichaEnquetesPdf`) traz cada distribuição em valores inteiros e
     * em porcentagem. O bloco vai para o fim do `<body>` (`use:portal`) e a caixa
     * do navegador gera o arquivo ("Salvar como PDF").
     *
     * O PDF saía em branco: a regra de impressão dependia da marca
     * `gs-imprimindo-fichas` no `<body>` e o documento era apagado no
     * `afterprint` — o painel do relatório também tira a marca nesse evento, e a
     * pré-visualização (re)montada depois dele pegava a página sem a marca (a
     * página do Moodle, invisível, empurrava o documento para depois da 1ª folha)
     * ou já sem o documento. Agora a regra vale pela **presença do documento**
     * (`body:has(> .gs-pdf-enquetes-doc)`), ele fica no topo na impressão e só sai
     * na próxima interação com a página, numa nova exportação ou ao fechar o card.
     */
    import { onDestroy, tick } from 'svelte';
    import { FilePdfOutline } from 'flowbite-svelte-icons';
    import { operationApi } from '../../lib/api';
    import { dataCurta } from '../../lib/datas';
    import type { ConfigApp } from '../../lib/mount';
    import { normalizarBusca } from '../../lib/texto';
    import { portal } from '../../lib/portal';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import FichaEnquetesPdf from './FichaEnquetesPdf.svelte';
    import type { GrupoEnquetesAgregado, ResumoEnquete } from '../tipos';

    let { config, enquetes }: { config: ConfigApp; enquetes: ResumoEnquete[] } = $props();

    let modalidade = $state(0);
    let busca = $state('');
    let escolhidos = $state<number[]>([]);
    let gerando = $state(false);
    let erro = $state('');
    let grupos = $state<GrupoEnquetesAgregado[]>([]);
    let geradoEm = $state(0);

    let modalidades = $derived([...new Map(enquetes.map((e) => [e.modalidadeid, e.modalidade])).entries()]
        .sort((a, b) => a[1].localeCompare(b[1], 'pt-BR')));
    // Os filtros só recortam as opções: as já escolhidas continuam no relatório.
    let opcoes = $derived(enquetes
        .filter((e) => !modalidade || e.modalidadeid === modalidade)
        .filter((e) => !busca.trim() || normalizarBusca(e.title || e.name).includes(normalizarBusca(busca.trim())))
        .sort((a, b) => b.timecreated - a.timecreated));
    let selecionadas = $derived(enquetes.filter((e) => escolhidos.includes(e.id)));
    let gruposEscolhidos = $derived(new Set(selecionadas.map((e) => e.modalidadeid)).size);

    function alternar(id: number, marcado: boolean): void {
        escolhidos = marcado ? [...new Set([...escolhidos, id])] : escolhidos.filter((x) => x !== id);
    }

    async function gerar(): Promise<void> {
        if (!selecionadas.length || gerando) {
            return;
        }
        gerando = true;
        erro = '';
        const r = await operationApi<{ grupos: GrupoEnquetesAgregado[] }>(config.apiUrl, config.sesskey,
            'relatorio_enquetes_agregado', { enqueteids: selecionadas.map((e) => e.id) });
        gerando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        geradoEm = Math.floor(Date.now() / 1000);
        grupos = r.grupos;
        await tick();
        window.print();
        // Depois da impressão o documento continua no <body> (escondido na tela):
        // a pré-visualização pode ser remontada depois do `afterprint`. Ele sai na
        // próxima interação com a página.
        aguardarInteracao();
    }

    let descartar: (() => void) | null = null;

    /** Descarta o documento na próxima interação (clique ou tecla) com a página. */
    function aguardarInteracao(): void {
        descartar?.();
        const limpar = (): void => {
            grupos = [];
            descartar?.();
        };
        // `setTimeout`: o clique que gerou o PDF não conta como a próxima interação.
        const temporizador = window.setTimeout(() => {
            document.addEventListener('pointerdown', limpar, true);
            document.addEventListener('keydown', limpar, true);
        }, 0);
        descartar = () => {
            window.clearTimeout(temporizador);
            document.removeEventListener('pointerdown', limpar, true);
            document.removeEventListener('keydown', limpar, true);
            descartar = null;
        };
    }

    onDestroy(() => descartar?.());
</script>

<div class="gs-pdf-enquetes">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    <div class="gs-pdf-enquetes-filtros">
        <label class="sys-label" for="gs-pdf-enquete-modalidade">
            Modalidade
            <select id="gs-pdf-enquete-modalidade" class="sys-selecao sys-selecao-sm" bind:value={modalidade}>
                <option value={0}>Todas</option>
                {#each modalidades as [id, nome] (id)}<option value={id}>{nome}</option>{/each}
            </select>
        </label>
        <label class="sys-label" for="gs-pdf-enquete-busca">
            Buscar
            <input id="gs-pdf-enquete-busca" class="sys-campo" type="search" bind:value={busca}
                placeholder="Título da enquete" />
        </label>
    </div>

    <fieldset class="gs-pdf-enquetes-lista">
        <legend class="sys-label">Enquetes</legend>
        {#if opcoes.length === 0}
            <p class="sys-vazio">Nenhuma enquete com os filtros escolhidos.</p>
        {:else}
            <div class="gs-pdf-enquetes-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={() => (escolhidos = [...new Set([...escolhidos, ...opcoes.map((e) => e.id)])])}>
                    Selecionar todas
                </button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    disabled={escolhidos.length === 0} onclick={() => (escolhidos = [])}>
                    Limpar
                </button>
            </div>
            <ul>
                {#each opcoes as enquete (enquete.id)}
                    <li>
                        <label>
                            <input type="checkbox" class="sys-caixa-selecao"
                                checked={escolhidos.includes(enquete.id)}
                                onchange={(e) => alternar(enquete.id, e.currentTarget.checked)} />
                            <span>{enquete.title || enquete.name}</span>
                            <span class="sys-muted">
                                {enquete.modalidade} · {enquete.respondidos} de {enquete.enviados} respondidas
                                · {dataCurta(enquete.datainicio)} a {dataCurta(enquete.datafim)}
                            </span>
                        </label>
                    </li>
                {/each}
            </ul>
        {/if}
    </fieldset>

    <div class="gs-pdf-enquetes-gerar">
        {#if selecionadas.length}
            <span class="sys-muted" role="status">
                {selecionadas.length} enquete(s) em {gruposEscolhidos}
                {gruposEscolhidos === 1 ? 'modalidade' : 'modalidades'}
            </span>
        {/if}
        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
            disabled={selecionadas.length === 0 || gerando} aria-busy={gerando} onclick={() => void gerar()}>
            <FilePdfOutline />
            {gerando ? 'Preparando…' : `Exportar em PDF (${selecionadas.length})`}
        </button>
    </div>
</div>

{#if grupos.length}
    <!-- Só o documento vai para a impressão: a regra vale pela presença dele no <body>. -->
    <section class="gs-relatorio-impressao gs-impressao-fichas gs-pdf-enquetes-doc" use:portal
        aria-label="Relatório agregado de enquetes para impressão">
        <FichaEnquetesPdf {grupos} {geradoEm} />
    </section>
{/if}

<style>
    .gs-pdf-enquetes {
        display: grid;
        gap: 0.75rem;
    }
    .gs-pdf-enquetes-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        align-items: flex-end;
    }
    .gs-pdf-enquetes-filtros label {
        display: grid;
        gap: 0.25rem;
        margin: 0;
    }
    .gs-pdf-enquetes-lista {
        margin: 0;
        padding: 0;
        border: 0;
        display: grid;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-pdf-enquetes-acoes,
    .gs-pdf-enquetes-gerar {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: center;
    }
    .gs-pdf-enquetes-gerar {
        justify-content: flex-end;
    }
    .gs-pdf-enquetes-lista ul {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.35rem;
        max-height: 18rem;
        overflow: auto;
    }
    .gs-pdf-enquetes-lista label {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0;
        cursor: pointer;
    }
    .gs-pdf-enquetes-doc {
        display: none;
    }
    @media print {
        /* Com o documento no <body>, o resto da página sai do fluxo (sem ocupar
           folhas em branco), sem depender da marca `gs-imprimindo-fichas`. */
        :global(body:has(> .gs-pdf-enquetes-doc) > *:not(.gs-pdf-enquetes-doc)) {
            display: none !important;
        }
        :global(body:has(> .gs-pdf-enquetes-doc)) {
            margin: 0 !important;
            padding: 0 !important;
        }
        .gs-pdf-enquetes-doc {
            display: block !important;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }
        .gs-pdf-enquetes-doc,
        .gs-pdf-enquetes-doc :global(*) {
            visibility: visible;
        }
    }
</style>
