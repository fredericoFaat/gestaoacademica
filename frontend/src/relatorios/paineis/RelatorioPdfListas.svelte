<script lang="ts">
    /**
     * Card "Relatório em PDF" do relatório de listas de presença.
     *
     * A escolha vai em cascata: o **curso acadêmico**, depois as **unidades
     * didáticas** do currículo dele e, por fim, as **listas de presença** dessas
     * unidades (as do projeto pedagógico do vínculo do curso cujos eventos são das
     * unidades escolhidas). O botão entrega as listas e o que foi escolhido ao
     * painel, que monta o mesmo documento do Imprimir/PDF (listas incluídas,
     * discentes consolidados e a ficha de cada lista) e abre a caixa de
     * impressão — "Salvar como PDF" gera o arquivo.
     *
     * O mesmo card serve ao relatório de **diários de instrução**: a linha do
     * diário tem a mesma forma (`projetoid`, `unidadeids`, `eventosdatas`), e só
     * os rótulos mudam (`rotuloItens`, `nomeItens`, `nenhum`, `idBase`).
     */
    import { untrack } from 'svelte';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import { dataCurta } from '../../lib/datas';
    import type { CursoListas, FiltroPdfListas, ResumoLista } from '../tipos';

    let {
        cursos,
        listas,
        gerando = false,
        rotuloItens = 'Listas de presença',
        nomeItens = 'lista(s) de presença',
        nenhum = 'Nenhuma lista de presença',
        idBase = 'gs-pdf',
        aoGerar,
    }: {
        cursos: CursoListas[];
        listas: ResumoLista[];
        gerando?: boolean;
        /** Rótulo do seletor dos registros ("Listas de presença", "Diários de instrução"). */
        rotuloItens?: string;
        /** Contagem nas mensagens ("lista(s) de presença", "diário(s) de instrução"). */
        nomeItens?: string;
        /** Começo das mensagens de vazio ("Nenhuma lista de presença", "Nenhum diário de instrução"). */
        nenhum?: string;
        /** Prefixo dos ids dos campos, para os dois cards não repetirem ids. */
        idBase?: string;
        aoGerar: (listas: ResumoLista[], filtro: FiltroPdfListas) => void;
    } = $props();

    let cursoid = $state(0);
    let unidadeids = $state<number[]>([]);
    let listaids = $state<number[]>([]);
    // Filtro pela data do evento da lista (`aaaa-mm-dd`; vazio = todas as datas).
    let dataEvento = $state('');

    let curso = $derived(cursos.find((item) => item.id === cursoid) ?? null);
    let opcoesUnidades = $derived((curso?.unidades ?? []).map((unidade) => ({ id: unidade.id, nome: unidade.nome })));

    /** `aaaa-mm-dd` → `dd/mm/aaaa`, sem passar pelo fuso do navegador. */
    function dataBr(iso: string): string {
        const [ano, mes, dia] = iso.split('-');
        return ano && mes && dia ? `${dia}/${mes}/${ano}` : iso;
    }
    /** Primeiro evento da lista (data e início), para ordenar e mostrar. */
    function primeiroEvento(lista: ResumoLista): string {
        const evento = lista.eventosdatas?.[0];
        return evento ? `${evento.data} ${evento.starttime}` : '';
    }
    /** Data e horário dos eventos da lista, como aparecem na opção. */
    function rotuloEvento(lista: ResumoLista): string {
        const eventos = lista.eventosdatas ?? [];
        if (eventos.length === 0) return `criada em ${dataCurta(lista.timecreated)}`;
        const datas = [...new Set(eventos.map((evento) => evento.data))];
        const primeiro = eventos[0];
        return datas.length === 1
            ? `evento ${dataBr(primeiro.data)} ${primeiro.starttime}–${primeiro.endtime}`
            : `eventos ${datas.map(dataBr).join(', ')}`;
    }

    // Listas do projeto do curso com ao menos um evento das unidades escolhidas,
    // na ordem dos eventos (a ordem das aulas).
    let listasDasUnidades = $derived(curso && unidadeids.length > 0
        ? listas
            .filter((lista) => curso.projetoids.includes(Number(lista.projetoid ?? 0))
                && (lista.unidadeids ?? []).some((id) => unidadeids.includes(id)))
            .sort((a, b) => primeiroEvento(a).localeCompare(primeiroEvento(b)) || a.id - b.id)
        : []);
    // A data do evento só recorta as opções: o que já foi escolhido continua no
    // relatório (dá para juntar listas de datas diferentes).
    let listasVisiveis = $derived(dataEvento === ''
        ? listasDasUnidades
        : listasDasUnidades.filter((lista) => (lista.eventosdatas ?? []).some((evento) => evento.data === dataEvento)));
    let opcoesListas = $derived(listasVisiveis.map((lista) => ({
        id: lista.id,
        nome: `${lista.title || lista.name} · ${rotuloEvento(lista)}`,
    })));
    // Rótulo das escolhidas que o filtro de data escondeu (a etiqueta não vira id cru).
    let nomesListas = $derived(Object.fromEntries(listasDasUnidades.map((lista) =>
        [lista.id, `${lista.title || lista.name} · ${rotuloEvento(lista)}`])));
    let escolhidas = $derived(listasDasUnidades.filter((lista) => listaids.includes(lista.id)));
    let ocultasPeloFiltro = $derived(escolhidas.filter((lista) => !listasVisiveis.includes(lista)).length);

    // Trocar o curso recomeça a cascata; trocar as unidades tira da escolha as
    // listas que deixaram de ser delas.
    $effect(() => {
        cursoid;
        untrack(() => {
            unidadeids = [];
            listaids = [];
            dataEvento = '';
        });
    });
    $effect(() => {
        const disponiveis = new Set(listasDasUnidades.map((lista) => lista.id));
        untrack(() => {
            const mantidas = listaids.filter((id) => disponiveis.has(id));
            if (mantidas.length !== listaids.length) listaids = mantidas;
        });
    });

    function gerar(): void {
        if (!curso || escolhidas.length === 0) return;
        aoGerar(escolhidas, {
            curso: curso.nome,
            turma: (curso.turmas ?? []).join(', '),
            unidades: (curso.unidades ?? []).filter((u) => unidadeids.includes(u.id)).map((u) => u.nome),
        });
    }
</script>

<div class="gs-pdf-listas">
    {#if cursos.length === 0}
        <p class="sys-vazio">{nenhum} ligado(a) a um curso acadêmico.</p>
    {:else}
        <div class="gs-pdf-listas-campos">
            <div>
                <label class="sys-label" for={`${idBase}-curso`}>Curso</label>
                <select id={`${idBase}-curso`} class="sys-selecao" bind:value={cursoid}>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as item (item.id)}
                        <option value={item.id}>{item.nome}</option>
                    {/each}
                </select>
            </div>

            {#if curso}
                <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidades} bind:selecionados={unidadeids}
                    textoVazio="Nenhuma unidade didática no currículo deste curso." />
            {/if}

            {#if curso && unidadeids.length > 0}
                <div class="gs-pdf-listas-data">
                    <label class="sys-label" for={`${idBase}-data-evento`}>Data do evento</label>
                    <div class="gs-pdf-listas-data-campo">
                        <input id={`${idBase}-data-evento`} class="sys-campo" type="date" bind:value={dataEvento} />
                        {#if dataEvento !== ''}
                            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                onclick={() => (dataEvento = '')}>
                                Todas as datas
                            </button>
                        {/if}
                    </div>
                </div>
                <div class="gs-pdf-listas-escolha">
                    <MultiSelect rotulo={rotuloItens} opcoes={opcoesListas} bind:selecionados={listaids}
                        nomes={nomesListas}
                        textoVazio={dataEvento !== ''
                            ? `${nenhum} das unidades escolhidas com evento em ${dataBr(dataEvento)}.`
                            : `${nenhum} das unidades didáticas escolhidas.`} />
                    {#if ocultasPeloFiltro > 0}
                        <p class="sys-muted" role="status">
                            {ocultasPeloFiltro} {nomeItens} escolhido(s) de outras datas continuam no relatório.
                        </p>
                    {/if}
                    {#if opcoesListas.length > 0}
                        <div class="gs-pdf-listas-lote">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                onclick={() => (listaids = [...new Set([...listaids, ...listasVisiveis.map((lista) => lista.id)])])}>
                                Selecionar todas ({opcoesListas.length})
                            </button>
                            {#if listaids.length > 0}
                                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                    onclick={() => (listaids = [])}>
                                    Limpar
                                </button>
                            {/if}
                        </div>
                    {/if}
                </div>
            {/if}
        </div>

        <div class="gs-pdf-listas-acoes">
            <p class="sys-muted" role="status">
                {escolhidas.length === 0
                    ? `Escolha o curso, as unidades didáticas e ${rotuloItens.toLowerCase()} do relatório.`
                    : `${escolhidas.length} ${nomeItens} no relatório.`}
            </p>
            <button type="button" class="sys-botao sys-botao-primario"
                disabled={gerando || escolhidas.length === 0} aria-busy={gerando} onclick={gerar}>
                {gerando ? 'Preparando o relatório…' : 'Relatório em PDF'}
            </button>
        </div>
    {/if}
</div>

<style>
    .gs-pdf-listas {
        display: grid;
        gap: 0.75rem;
    }
    .gs-pdf-listas-campos {
        display: grid;
        gap: 0.6rem;
        max-width: 48rem;
    }
    .gs-pdf-listas-data {
        display: grid;
        gap: 0.25rem;
    }
    .gs-pdf-listas-data-campo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
    }
    .gs-pdf-listas-data-campo .sys-campo {
        max-width: 12rem;
    }
    .gs-pdf-listas-escolha {
        display: grid;
        gap: 0.35rem;
    }
    .gs-pdf-listas-lote {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .gs-pdf-listas-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
    }
    .gs-pdf-listas-acoes p {
        margin: 0;
    }
</style>
