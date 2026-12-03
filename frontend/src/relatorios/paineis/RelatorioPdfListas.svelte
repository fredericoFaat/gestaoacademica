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

<div class="gs-md-corpo gs-pdf-corpo">
    <aside class="gs-md-lateral" aria-label="Filtros do relatório por dia">
        <h4 class="gs-md-secao">Filtros</h4>
        {#if cursos.length === 0}
            <p class="gs-md-vazio">{nenhum} ligado(a) a um curso acadêmico.</p>
        {:else}
            <div class="gs-md-campos gs-pdf-filtros">
                <div class="gs-pdf-campo">
                    <label class="sys-label" for={`${idBase}-curso`}>Curso acadêmico</label>
                    <select id={`${idBase}-curso`} class="sys-selecao gs-pdf-controle" bind:value={cursoid}>
                        <option value={0}>Selecione o curso…</option>
                        {#each cursos as item (item.id)}
                            <option value={item.id}>{item.nome}</option>
                        {/each}
                    </select>
                </div>

                {#if curso && unidadeids.length > 0}
                    <div class="gs-pdf-campo">
                        <label class="sys-label" for={`${idBase}-data-evento`}>Data do evento</label>
                        <div class="gs-pdf-listas-data-campo">
                            <input id={`${idBase}-data-evento`} class="sys-campo gs-pdf-controle" type="date"
                                bind:value={dataEvento} />
                            {#if dataEvento !== ''}
                                <button type="button" class="gs-md-botao gs-md-botao-contorno gs-pdf-btn-sm"
                                    onclick={() => (dataEvento = '')}>
                                    Todas as datas
                                </button>
                            {/if}
                        </div>
                    </div>
                {/if}
            </div>

            {#if curso}
                <h4 class="gs-md-secao">Resumo da seleção</h4>
                <ul class="gs-md-vinculos">
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-pdf-rotulo">Curso</span>
                            {curso.nome}
                        </span>
                    </li>
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-pdf-rotulo">Unidades selecionadas</span>
                            {unidadeids.length} de {opcoesUnidades.length}
                        </span>
                    </li>
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-pdf-rotulo">{rotuloItens} no PDF</span>
                            {escolhidas.length}
                        </span>
                    </li>
                </ul>
            {/if}
        {/if}
    </aside>

    <section class="gs-md-conteudo" aria-label="Seleção de unidades e listas para PDF">
        <h4 class="gs-md-secao">Fichas de presença em PDF por dia</h4>

        {#if cursos.length === 0}
            <div class="gs-md-painel">
                <p class="sys-vazio">{nenhum} ligado(a) a um curso acadêmico.</p>
            </div>
        {:else if !curso}
            <div class="gs-md-painel">
                <p class="gs-md-nota">
                    Selecione um curso acadêmico nos filtros ao lado para escolher as unidades didáticas e
                    {rotuloItens.toLowerCase()} que irão compor o PDF.
                </p>
            </div>
        {:else}
            <div class="gs-md-painel gs-pdf-quadro">
                <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidades} bind:selecionados={unidadeids}
                    textoVazio="Nenhuma unidade didática no currículo deste curso." />

                {#if unidadeids.length > 0}
                    <div class="gs-pdf-listas-escolha">
                        <MultiSelect rotulo={rotuloItens} opcoes={opcoesListas} bind:selecionados={listaids}
                            nomes={nomesListas}
                            textoVazio={dataEvento !== ''
                                ? `${nenhum} das unidades escolhidas com evento em ${dataBr(dataEvento)}.`
                                : `${nenhum} das unidades didáticas escolhidas.`} />
                        {#if ocultasPeloFiltro > 0}
                            <p class="gs-md-nota" role="status">
                                {ocultasPeloFiltro} {nomeItens} escolhido(s) de outras datas continuam no relatório.
                            </p>
                        {/if}
                        {#if opcoesListas.length > 0}
                            <div class="gs-pdf-listas-lote">
                                <button type="button" class="gs-md-botao gs-md-botao-contorno gs-pdf-btn-sm"
                                    onclick={() => (listaids = [...new Set([...listaids, ...listasVisiveis.map((lista) => lista.id)])])}>
                                    Selecionar todas ({opcoesListas.length})
                                </button>
                                {#if listaids.length > 0}
                                    <button type="button" class="gs-md-botao gs-md-botao-contorno gs-pdf-btn-sm"
                                        onclick={() => (listaids = [])}>
                                        Limpar
                                    </button>
                                {/if}
                            </div>
                        {/if}
                    </div>
                {/if}
            </div>

            <footer class="gs-md-rodape gs-pdf-rodape">
                <p class="gs-md-nota" role="status">
                    {escolhidas.length === 0
                        ? `Escolha o curso, as unidades didáticas e ${rotuloItens.toLowerCase()} do relatório.`
                        : `${escolhidas.length} ${nomeItens} no relatório.`}
                </p>
                <button type="button" class="gs-md-botao gs-md-botao-primario"
                    disabled={gerando || escolhidas.length === 0} aria-busy={gerando} onclick={gerar}>
                    {gerando ? 'Preparando o relatório…' : 'Relatório em PDF'}
                </button>
            </footer>
        {/if}
    </section>
</div>

<style>
    .gs-pdf-corpo {
        grid-template-columns: 20rem minmax(0, 1fr);
    }
    .gs-pdf-campo {
        display: grid;
        gap: 0.15rem;
        min-width: 0;
    }
    .gs-pdf-campo .sys-label {
        margin-bottom: 0.1rem;
        font-size: 0.8rem;
    }
    .gs-pdf-controle {
        width: 100%;
        min-width: 0;
        min-height: 2.15rem;
        padding: 0.35rem 0.6rem;
        border-radius: 0;
        font-size: 0.84rem;
    }
    .gs-pdf-listas-data-campo {
        display: grid;
        gap: 0.4rem;
    }
    .gs-pdf-rotulo {
        display: block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-pdf-quadro {
        display: grid;
        gap: 0.85rem;
    }
    .gs-pdf-listas-escolha {
        display: grid;
        gap: 0.45rem;
    }
    .gs-pdf-listas-lote {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .gs-pdf-btn-sm {
        padding: 0.25rem 0.6rem;
        font-size: 0.78rem;
    }
    .gs-pdf-rodape {
        align-items: center;
        justify-content: space-between;
        padding-inline: 0;
        padding-bottom: 0;
    }
    @media (max-width: 1024px) {
        .gs-pdf-corpo {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-pdf-corpo > .gs-md-lateral {
            border-inline-end: 0;
            border-bottom: 1px solid var(--color-base-300);
        }
        .gs-pdf-filtros {
            grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
            gap: 0.6rem;
        }
    }
</style>
