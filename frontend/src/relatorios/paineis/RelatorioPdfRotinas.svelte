<script lang="ts">
    /**
     * "Relatório em PDF" do relatório de diários de rotina — o mesmo card dos
     * relatórios de lista de presença e de diário de instrução: escolha do **curso
     * acadêmico**, filtro pela **data** (dia marcado do diário ou data de um
     * registro) e a multiseleção dos **diários de rotina**, com Selecionar
     * todas/Limpar. O botão gera só as fichas (`FichaRotinaPdf`), impressas
     * sozinhas: o bloco vai para o fim do `<body>` (`use:portal`) e a caixa do
     * navegador gera o arquivo ("Salvar como PDF").
     *
     * Mesma correção do PDF agregado de enquetes: a regra de impressão vale pela
     * **presença do documento** (`body:has(> .gs-pdf-rotinas-doc)`), não pela marca
     * `gs-imprimindo-fichas` que o painel do relatório tira no `afterprint`, e o
     * documento não é apagado nesse evento — a pré-visualização (re)montada depois
     * dele saía em branco. Ele sai na próxima interação com a página, numa nova
     * geração ou ao fechar o card.
     */
    import { onDestroy, tick, untrack } from 'svelte';
    import { FilePdfOutline } from 'flowbite-svelte-icons';
    import { portal } from '../../lib/portal';
    import { dataHora } from '../../lib/datas';
    import FichaRotinaPdf from './FichaRotinaPdf.svelte';
    import type { ResumoRotina } from '../tipos';

    let { rotinas }: { rotinas: ResumoRotina[] } = $props();

    let curso = $state('');
    let data = $state('');
    let escolhidos = $state<number[]>([]);
    let imprimindo = $state<ResumoRotina[]>([]);

    let cursos = $derived([...new Set(rotinas.map((r) => r.curso).filter(Boolean))].sort());

    /** Dias do diário (aaaa-mm-dd): os marcados na matriz e os dos registros. */
    function diasDe(rotina: ResumoRotina): string[] {
        return [...(rotina.dias ?? []), ...rotina.registros.map((r) => r.datacalendario).filter(Boolean)];
    }

    // O filtro de data só recorta as opções: os já escolhidos de outras datas
    // continuam no relatório (como no card das listas de presença).
    let opcoes = $derived(rotinas
        .filter((r) => !curso || r.curso === curso)
        .filter((r) => !data || diasDe(r).includes(data))
        .sort((a, b) => a.timecreated - b.timecreated));
    let selecionados = $derived(rotinas.filter((r) => escolhidos.includes(r.id)
        && (!curso || r.curso === curso)));

    // Trocar de curso tira da escolha os diários de outro curso. A escolha é lida
    // em `untrack`: lida e regravada no mesmo efeito, cada marcação disparava o
    // efeito de novo (`effect_update_depth_exceeded`).
    $effect(() => {
        const atual = curso;
        untrack(() => {
            const mantidos = escolhidos.filter((id) => {
                const rotina = rotinas.find((r) => r.id === id);
                return rotina && (!atual || rotina.curso === atual);
            });
            if (mantidos.length !== escolhidos.length) {
                escolhidos = mantidos;
            }
        });
    });

    function alternar(id: number, marcado: boolean): void {
        escolhidos = marcado ? [...new Set([...escolhidos, id])] : escolhidos.filter((x) => x !== id);
    }

    async function gerar(): Promise<void> {
        if (!selecionados.length) {
            return;
        }
        imprimindo = [...selecionados];
        await tick();
        window.print();
        // O documento continua no <body> (escondido na tela) depois da impressão:
        // a pré-visualização pode ser remontada depois do `afterprint`.
        aguardarInteracao();
    }

    let descartar: (() => void) | null = null;

    /** Descarta o documento na próxima interação (clique ou tecla) com a página. */
    function aguardarInteracao(): void {
        descartar?.();
        const limpar = (): void => {
            imprimindo = [];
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

<div class="gs-pdf-rotinas">
    <div class="gs-pdf-rotinas-filtros">
        <label class="sys-label" for="gs-pdf-rotina-curso">
            Curso acadêmico
            <select id="gs-pdf-rotina-curso" class="sys-selecao sys-selecao-sm" bind:value={curso}>
                <option value="">Todos</option>
                {#each cursos as item (item)}<option value={item}>{item}</option>{/each}
            </select>
        </label>
        <label class="sys-label" for="gs-pdf-rotina-data">
            Data do registro
            <input id="gs-pdf-rotina-data" class="sys-campo" type="date" bind:value={data} />
        </label>
    </div>

    <fieldset class="gs-pdf-rotinas-lista">
        <legend class="sys-label">Diários de rotina</legend>
        {#if opcoes.length === 0}
            <p class="sys-vazio">Nenhum diário de rotina com os filtros escolhidos.</p>
        {:else}
            <div class="gs-pdf-rotinas-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={() => (escolhidos = [...new Set([...escolhidos, ...opcoes.map((r) => r.id)])])}>
                    Selecionar todas
                </button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    disabled={escolhidos.length === 0} onclick={() => (escolhidos = [])}>
                    Limpar
                </button>
            </div>
            <ul>
                {#each opcoes as rotina (rotina.id)}
                    <li>
                        <label>
                            <input type="checkbox" class="sys-caixa-selecao"
                                checked={escolhidos.includes(rotina.id)}
                                onchange={(e) => alternar(rotina.id, e.currentTarget.checked)} />
                            <span>{rotina.title || rotina.name}</span>
                            <span class="sys-muted">
                                {rotina.curso || 'Sem curso'} · {rotina.totalregistros} registro(s)
                                · enviado em {dataHora(rotina.timecreated)}
                            </span>
                        </label>
                    </li>
                {/each}
            </ul>
        {/if}
    </fieldset>

    <div class="gs-pdf-rotinas-gerar">
        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
            disabled={selecionados.length === 0} onclick={() => void gerar()}>
            <FilePdfOutline />
            Relatório em PDF ({selecionados.length})
        </button>
    </div>
</div>

{#if imprimindo.length}
    <!-- Só as fichas vão para a impressão: a regra vale pela presença do documento no <body>. -->
    <section class="gs-relatorio-impressao gs-impressao-fichas gs-pdf-rotinas-doc" use:portal
        aria-label="Diários de rotina para impressão">
        <FichaRotinaPdf rotinas={imprimindo} />
    </section>
{/if}

<style>
    .gs-pdf-rotinas {
        display: grid;
        gap: 0.75rem;
    }
    .gs-pdf-rotinas-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        align-items: flex-end;
    }
    .gs-pdf-rotinas-filtros label {
        display: grid;
        gap: 0.25rem;
        margin: 0;
    }
    .gs-pdf-rotinas-lista {
        margin: 0;
        padding: 0;
        border: 0;
        display: grid;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-pdf-rotinas-acoes,
    .gs-pdf-rotinas-gerar {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .gs-pdf-rotinas-gerar {
        justify-content: flex-end;
    }
    .gs-pdf-rotinas-lista ul {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.35rem;
        max-height: 18rem;
        overflow: auto;
    }
    .gs-pdf-rotinas-lista label {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0;
        cursor: pointer;
    }
    /* O documento só existe na impressão. */
    .gs-pdf-rotinas-doc {
        display: none;
    }
    /* A impressão do Relatório esconde tudo (`body * { visibility: hidden }`):
       o documento volta a aparecer, com os elementos da ficha (outro componente). */
    @media print {
        /* Com o documento no <body>, o resto da página sai do fluxo (sem folhas em
           branco), sem depender da marca `gs-imprimindo-fichas`. */
        :global(body:has(> .gs-pdf-rotinas-doc) > *:not(.gs-pdf-rotinas-doc)) {
            display: none !important;
        }
        :global(body:has(> .gs-pdf-rotinas-doc)) {
            margin: 0 !important;
            padding: 0 !important;
        }
        .gs-pdf-rotinas-doc {
            display: block !important;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }
        .gs-pdf-rotinas-doc,
        .gs-pdf-rotinas-doc :global(*) {
            visibility: visible;
        }
    }
</style>
