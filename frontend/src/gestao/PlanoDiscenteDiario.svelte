<script module lang="ts">
    /** Situação do discente por tipo de referência (`_historico_status`). */
    export interface SituacaoDiscentePlano {
        unidade?: Record<number, string>;
        ementa?: Record<number, string>;
        conteudo?: Record<number, string>;
        /** Cursos acadêmicos em cuja turma o discente está. */
        cursos?: number[];
    }
</script>

<script lang="ts">
    // Cronograma de aprendizagem do evento escolhido, visto por um discente do diário:
    // a estrutura (tópico, metodologias, ementas e conteúdos) é a mesma da turma, e
    // a situação de cada unidade, ementa e conteúdo é a dele. A situação é
    // **automática** e só leitura aqui: o servidor a recalcula ao salvar o diário
    // (`situacoes_academicas`: diário do discente em todos os eventos do plano que
    // trabalham o conteúdo = concluído; em alguns = em andamento).
    import { SEM_DATA } from '../lib/datas';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import type { ListaPresencaEventoMoodle, Opcao, SelecaoDiscenteDiario } from '../lib/types';
    import Selo from '../lib/ui/Selo.svelte';
    import { rotuloSituacao, tomSituacao } from './plano/tipos';
    import type { ItemPlano, LinhaPlano } from './PlanoEventosDiario.svelte';

    type Tipo = 'unidade' | 'ementa' | 'conteudo';

    let {
        nome, linhas, eventos, situacao, carregando = false,
        selecao = $bindable(), ementasOpcoes = [], conteudosOpcoes = [], metodologiasOpcoes = [],
        podarCatalogo = true,
    }: {
        nome: string;
        /** Metodologias, ementas e conteúdos do discente no diário (gravados com ele). */
        selecao?: SelecaoDiscenteDiario;
        ementasOpcoes?: Opcao[];
        /** Catálogo dos conteúdos das ementas oferecidas, com as ementas de cada um. */
        conteudosOpcoes?: (Opcao & { ementaids?: number[] })[];
        metodologiasOpcoes?: Opcao[];
        /** Registro novo: a ementa fora do catálogo (sem designação) sai da seleção. */
        podarCatalogo?: boolean;
        linhas: LinhaPlano[];
        eventos: ListaPresencaEventoMoodle[];
        situacao: SituacaoDiscentePlano | undefined;
        carregando?: boolean;
    } = $props();

    // Conteúdos oferecidos ao discente: os das ementas escolhidas para ele.
    let conteudosDoDiscente = $derived(conteudosOpcoes.filter((conteudo) =>
        (conteudo.ementaids ?? []).some((id) => (selecao?.ementaids ?? []).includes(id))));

    $effect(() => {
        // Tirar uma ementa tira os conteúdos dela; a ementa fora do catálogo do
        // diário (unidades dos eventos) sai no registro novo. Só reatribui quando
        // algo sai, para não reentrar no efeito.
        if (!selecao) return;
        const atual = selecao;
        let ementas = atual.ementaids;
        if (podarCatalogo && ementasOpcoes.length > 0) {
            const validas = ementas.filter((id) => ementasOpcoes.some((opcao) => opcao.id === id));
            if (validas.length !== ementas.length) ementas = validas;
        }
        let conteudos = atual.conteudoids;
        if (ementas.length === 0) {
            if (conteudos.length > 0) conteudos = [];
        } else if (conteudosOpcoes.length > 0) {
            const validos = conteudos.filter((id) => conteudosOpcoes.some((c) =>
                c.id === id && (c.ementaids ?? []).some((e) => ementas.includes(e))));
            if (validos.length !== conteudos.length) conteudos = validos;
        }
        if (ementas !== atual.ementaids || conteudos !== atual.conteudoids) {
            selecao = { ...atual, ementaids: ementas, conteudoids: conteudos };
        }
    });

    /*
     * Divergência com o cronograma de aprendizagem da turma: o cronograma de aprendizagem da turma nos eventos é a união das
     * linhas (`linhas`, as de `diario_plano`). O que o discente tem a mais está
     * **fora do cronograma de aprendizagem da turma**; o que a turma prevê e ele não tem foi **retirado**.
     * A comparação é só da tela: a gravação não muda.
     */
    type Diferenca = { id: number; nome: string };
    type Divergencia = { rotulo: string; fora: Diferenca[]; retirados: Diferenca[] };

    function nomes(opcoes: Opcao[], itens: { id: number; nome: string; sigla?: string }[]): Map<number, string> {
        const mapa = new Map<number, string>();
        for (const item of itens) mapa.set(item.id, item.sigla ? `${item.sigla} — ${item.nome}` : item.nome);
        for (const opcao of opcoes) if (!mapa.has(opcao.id)) mapa.set(opcao.id, opcao.nome);
        return mapa;
    }

    function comparar(rotulo: string, escolhidos: number[], turma: { id: number; nome: string; sigla?: string }[],
        opcoes: Opcao[]): Divergencia {
        const daTurma = new Set(turma.map((item) => item.id));
        const doDiscente = new Set(escolhidos);
        const rotulos = nomes(opcoes, turma);
        const item = (id: number): Diferenca => ({ id, nome: rotulos.get(id) ?? `#${id}` });
        return {
            rotulo,
            fora: [...doDiscente].filter((id) => !daTurma.has(id)).map(item),
            retirados: [...daTurma].filter((id) => !doDiscente.has(id)).map(item),
        };
    }

    /** Itens distintos do cronograma de aprendizagem da turma nas linhas (a mesma metodologia em dois tópicos conta uma vez). */
    function daTurma(campo: 'metodologias' | 'ementas' | 'conteudos'): ItemPlano[] {
        const mapa = new Map<number, ItemPlano>();
        for (const linha of linhas) for (const item of linha[campo]) mapa.set(item.id, item);
        return [...mapa.values()];
    }

    let divergencias = $derived.by((): Divergencia[] => {
        if (!selecao || linhas.length === 0) return [];
        return [
            comparar('Metodologias', selecao.metodologiaids, daTurma('metodologias'), metodologiasOpcoes),
            comparar('Ementas', selecao.ementaids, daTurma('ementas'), ementasOpcoes),
            comparar('Conteúdos curriculares', selecao.conteudoids, daTurma('conteudos'), conteudosOpcoes),
        ].filter((d) => d.fora.length > 0 || d.retirados.length > 0);
    });
    let totalDivergencias = $derived(divergencias.reduce((n, d) => n + d.fora.length + d.retirados.length, 0));
    /** Ids divergentes por campo (para marcar no texto). */
    function diverge(rotulo: string, id: number): boolean {
        const d = divergencias.find((x) => x.rotulo === rotulo);
        return Boolean(d && (d.fora.some((i) => i.id === id) || d.retirados.some((i) => i.id === id)));
    }

    /** Unidades das linhas do plano, uma vez cada. */
    let unidadesDasLinhas = $derived([...new Map(linhas.map((linha) => [linha.unidadeid, linha])).values()]);
    /** Ementas e conteúdos das unidades dos eventos (o catálogo do diário). */
    let ementasDoCatalogo = $derived(ementasOpcoes.map((ementa) => ({
        ...ementa,
        conteudos: conteudosOpcoes.filter((conteudo) => (conteudo.ementaids ?? []).includes(ementa.id)),
    })));

    function situacaoDe(tipo: Tipo, id: number): string {
        return situacao?.[tipo]?.[id] ?? 'nao_concluido';
    }

    function nomeDoEvento(eventoid: number): string {
        return eventos.find((evento) => evento.id === eventoid)?.name ?? '';
    }

</script>

{#snippet situacaoItem(tipo: Tipo, id: number)}
    <Selo tom={tomSituacao(situacaoDe(tipo, id))} tamanho="sm">{rotuloSituacao(situacaoDe(tipo, id))}</Selo>
{/snippet}

<details class="gs-plano-discente">
    <summary>
        Cronograma de aprendizagem<span class="sr-only"> de {nome}</span>
        <span class="sys-muted">
            · {linhas.length} tópico(s)
            {#if selecao}
                · {selecao.metodologiaids.length} metodologia(s), {selecao.ementaids.length} ementa(s),
                {selecao.conteudoids.length} conteúdo(s)
            {/if}
        </span>
        {#if totalDivergencias > 0}
            <Selo tom="aviso" tamanho="sm">Diverge do cronograma de aprendizagem da turma ({totalDivergencias})</Selo>
        {:else if selecao && linhas.length > 0}
            <Selo tom="sucesso" tamanho="sm">Igual ao cronograma de aprendizagem da turma</Selo>
        {/if}
    </summary>
    {#if selecao}
        <!-- Metodologias, ementas e conteúdos do discente no evento: nascem com o plano
             da turma e são gravados no plano dele pelo "Salvar cronograma de aprendizagem". -->
        <fieldset class="gs-plano-discente-selecao">
            <legend class="sys-label">Metodologias, ementas e conteúdos de {nome} no evento</legend>
            <MultiSelect rotulo={`Metodologias didáticas de ${nome}`}
                opcoes={metodologiasOpcoes}
                bind:selecionados={selecao.metodologiaids}
                textoVazio="Nenhuma metodologia didática cadastrada." />
            <MultiSelect rotulo={`Ementas de ${nome}`}
                opcoes={ementasOpcoes}
                bind:selecionados={selecao.ementaids}
                textoVazio="Nenhuma ementa nas unidades didáticas dos eventos selecionados." />
            <MultiSelect rotulo={`Conteúdos curriculares de ${nome}`}
                opcoes={conteudosDoDiscente}
                bind:selecionados={selecao.conteudoids}
                desabilitado={selecao.ementaids.length === 0}
                textoVazio={selecao.ementaids.length === 0
                    ? 'Selecione ao menos uma ementa para ver os conteúdos curriculares.'
                    : 'Nenhum conteúdo curricular nas ementas selecionadas.'} />
        </fieldset>
        {#if divergencias.length > 0}
            <!-- O que diverge do cronograma de aprendizagem da turma nos eventos escolhidos. -->
            <div class="gs-plano-discente-divergencias" role="status">
                <p class="sys-label">Diferenças em relação ao cronograma de aprendizagem da turma</p>
                {#each divergencias as d (d.rotulo)}
                    <div class="gs-plano-discente-div-grupo">
                        <span class="gs-plano-discente-div-rotulo">{d.rotulo}</span>
                        <span class="gs-plano-discente-div-itens">
                            {#each d.fora as item (item.id)}
                                <span class="gs-div-item gs-div-fora" title="Marcado para o discente, mas fora do cronograma de aprendizagem da turma">+ {item.nome}</span>
                            {/each}
                            {#each d.retirados as item (item.id)}
                                <span class="gs-div-item gs-div-retirado" title="Previsto no cronograma de aprendizagem da turma, mas não marcado para o discente">− {item.nome}</span>
                            {/each}
                        </span>
                    </div>
                {/each}
                <p class="sys-muted gs-plano-discente-div-legenda">
                    <span class="gs-div-item gs-div-fora">+</span> fora do cronograma de aprendizagem da turma ·
                    <span class="gs-div-item gs-div-retirado">−</span> previsto na turma e não marcado para o discente
                </p>
            </div>
        {/if}
    {/if}
    {#if linhas.length === 0}
        <p class="sys-vazio">Os eventos selecionados não estão em nenhum cronograma de aprendizagem.</p>
    {:else}
        {#if carregando}
            <p class="sys-muted" role="status">Carregando a situação do discente…</p>
        {/if}
        {#each linhas as linha, indice (indice)}
            <div class="gs-plano-discente-linha">
                <p class="gs-plano-discente-topo">
                    <strong>{linha.topico.nome}</strong>
                    <span class="sys-muted">· {nomeDoEvento(linha.eventoid)} · {linha.topico.curso}</span>
                </p>
                <p>
                    <span class="sys-label">Unidade didática:</span>
                    {linha.unidadesigla ? `${linha.unidadesigla} — ${linha.unidade}` : linha.unidade || SEM_DATA}
                    {@render situacaoItem('unidade', linha.unidadeid)}
                </p>
                <p>
                    <span class="sys-label">Metodologias didáticas:</span>
                    {#if linha.metodologias.length === 0}
                        {SEM_DATA}
                    {:else}
                        {#each linha.metodologias as m, i (m.id)}
                            <span class:gs-div-retirado-texto={diverge('Metodologias', m.id)}>{m.sigla ? `${m.sigla} — ${m.nome}` : m.nome}</span>{i < linha.metodologias.length - 1 ? '; ' : ''}
                        {/each}
                    {/if}
                </p>
                <div>
                    <span class="sys-label">Ementas</span>
                    {#if linha.ementas.length === 0}
                        <p>{SEM_DATA}</p>
                    {:else}
                        <ul>
                            {#each linha.ementas as ementa (ementa.id)}
                                <li>
                                    <span class:gs-div-retirado-texto={diverge('Ementas', ementa.id)}>{ementa.nome}</span>
                                    {@render situacaoItem('ementa', ementa.id)}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
                <div>
                    <span class="sys-label">Conteúdos curriculares</span>
                    {#if linha.conteudos.length === 0}
                        <p>{SEM_DATA}</p>
                    {:else}
                        <ul>
                            {#each linha.conteudos as conteudo (conteudo.id)}
                                <li>
                                    <span class:gs-div-retirado-texto={diverge('Conteúdos curriculares', conteudo.id)}>{conteudo.nome}</span>
                                    {@render situacaoItem('conteudo', conteudo.id)}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
            </div>
        {/each}
    {/if}
</details>

<!-- Situação acadêmica do discente (só leitura): a unidade e as ementas e os
     conteúdos curriculares das unidades dos eventos. É recalculada pelo servidor
     ao salvar o diário — a mesma do Cronograma de aprendizagem e do Relatório discente. -->
<details class="gs-plano-discente">
    <summary>
        Situação acadêmica<span class="sr-only"> de {nome}</span>
        <span class="sys-muted">· ementas e conteúdos curriculares dos eventos</span>
    </summary>
    <p class="sys-muted">Atualizada automaticamente ao salvar o diário: diário do discente em todos os eventos
        do plano que trabalham o conteúdo = concluído; em alguns = em andamento.</p>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando a situação do discente…</p>
    {/if}
    {#if unidadesDasLinhas.length === 0 && ementasDoCatalogo.length === 0}
        <p class="sys-vazio">Nenhuma ementa nas unidades didáticas dos eventos selecionados.</p>
    {:else}
        {#each unidadesDasLinhas as linha (linha.unidadeid)}
            <p class="gs-plano-discente-situacao">
                <span class="sys-label">Unidade didática:</span>
                {linha.unidadesigla ? `${linha.unidadesigla} — ${linha.unidade}` : linha.unidade || SEM_DATA}
                {@render situacaoItem('unidade', linha.unidadeid)}
            </p>
        {/each}
        <ul class="gs-plano-discente-situacoes">
            {#each ementasDoCatalogo as ementa (ementa.id)}
                <li>
                    <div class="gs-plano-discente-situacao">
                        <span><span class="sys-label">Ementa:</span> {ementa.nome}</span>
                        {@render situacaoItem('ementa', ementa.id)}
                    </div>
                    {#if ementa.conteudos.length > 0}
                        <ul>
                            {#each ementa.conteudos as conteudo (conteudo.id)}
                                <li class="gs-plano-discente-situacao">
                                    <span>{conteudo.nome}</span>
                                    {@render situacaoItem('conteudo', conteudo.id)}
                                </li>
                            {/each}
                        </ul>
                    {:else}
                        <p class="sys-muted">Sem conteúdos curriculares nesta ementa.</p>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}
</details>

<style>
    .gs-plano-discente-situacoes,
    .gs-plano-discente-situacoes ul {
        list-style: none;
        margin: 0.3rem 0;
        padding-left: 0;
        display: grid;
        gap: 0.35rem;
    }
    .gs-plano-discente-situacoes ul {
        padding-left: 1.2rem;
    }
    .gs-plano-discente-situacao {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.3rem 0.8rem;
        margin: 0;
    }
    /* Divergência com o cronograma de aprendizagem da turma (cores só pelos tokens do tema). */
    .gs-plano-discente-divergencias {
        display: grid;
        gap: 0.3rem;
        margin-top: 0.5rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid color-mix(in srgb, var(--color-warning) 55%, transparent);
        border-left: 3px solid var(--color-warning);
        border-radius: var(--sys-raio);
        background: color-mix(in srgb, var(--color-warning) 8%, var(--sys-superficie));
    }
    .gs-plano-discente-divergencias p {
        margin: 0;
    }
    .gs-plano-discente-div-grupo {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.4rem;
    }
    .gs-plano-discente-div-rotulo {
        min-width: 10rem;
        font-weight: 600;
        font-size: 0.85rem;
    }
    .gs-plano-discente-div-itens {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    .gs-div-item {
        display: inline-block;
        padding: 0.05rem 0.5rem;
        border-radius: 999px;
        font-size: 0.8rem;
    }
    .gs-div-fora {
        background: color-mix(in srgb, var(--color-info) 18%, transparent);
        color: var(--sys-texto);
    }
    .gs-div-retirado {
        background: color-mix(in srgb, var(--color-error) 14%, transparent);
        color: var(--sys-texto);
        text-decoration: line-through;
    }
    .gs-plano-discente-div-legenda {
        font-size: 0.78rem;
    }
    /* No cronograma de aprendizagem da turma: o item previsto que o discente não tem. */
    .gs-div-retirado-texto {
        text-decoration: line-through;
        text-decoration-color: var(--color-error);
    }
    /* Ocupa a linha inteira do discente, abaixo de nome, observação e fatos. */
    .gs-plano-discente {
        grid-column: 1 / -1;
        padding: 0.35rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-plano-discente summary {
        cursor: pointer;
        font-size: 0.85rem;
        font-weight: 650;
    }
    .gs-plano-discente-linha {
        display: grid;
        gap: 0.3rem;
        margin-top: 0.5rem;
        padding: 0.5rem 0.6rem;
        border-left: 3px solid var(--sys-brand);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-plano-discente-linha p {
        margin: 0;
    }
    .gs-plano-discente-selecao {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
        gap: 0.6rem;
        min-width: 0;
        margin: 0.5rem 0 0;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-plano-discente-selecao legend {
        grid-column: 1 / -1;
        padding: 0 0.25rem;
    }
    .gs-plano-discente-linha li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
    }
    /* Situação mudada e ainda não gravada. */
    .gs-plano-discente-linha ul {
        display: grid;
        gap: 0.2rem;
        margin: 0.15rem 0 0;
        padding-left: 1.1rem;
    }
</style>
