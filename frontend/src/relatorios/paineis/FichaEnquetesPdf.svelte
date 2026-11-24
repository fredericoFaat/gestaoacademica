<script lang="ts">
    /**
     * Relatório agregado de enquetes — o PDF do card "Relatórios" do relatório de
     * enquetes, no modelo `RelatorioEnquete.pdf`. Um bloco por **modalidade** (as
     * enquetes com as mesmas perguntas são somadas), A4 em pé, em duas partes:
     *
     * 1. Cabeçalho da instituição, os quatro totais (enviados, respondidos,
     *    pendentes e taxa), a identificação da enquete e o gráfico da participação.
     * 2. "Resultados por pergunta" (nova página): barras horizontais em % nas
     *    perguntas de escolha (Likert e alternativas) com a leitura dos resultados,
     *    colunas em % nas notas (escala e numérica) com a média, e as respostas
     *    abertas em texto.
     *
     * Os gráficos são barras de HTML/CSS, não o ECharts (§6): o documento fica com
     * `display: none` na tela até a impressão, e o canvas do ECharts nasceria com
     * tamanho zero — as barras em CSS saem iguais na pré-visualização e no papel.
     */
    import { SEM_DATA, dataCurta } from '../../lib/datas';
    import type { GrupoEnquetesAgregado, PerguntaAgregada } from '../tipos';

    let { grupos, geradoEm }: { grupos: GrupoEnquetesAgregado[]; geradoEm: number } = $props();

    const TIPOS: Record<string, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: 'Múltipla escolha',
        numerica: 'Numérica',
        escala10: 'Escala de 1 a 10',
        likert5: 'Escala Likert',
    };

    const ESCOLHA = ['likert5', 'alternativas5'];
    const NOTAS = ['escala10', 'numerica'];
    const ABERTAS = ['curta', 'longa'];

    type Item = { rotulo: string; total: number; percentual: number };

    /** Número com vírgula e no máximo uma casa (ex.: 3,5). */
    function num(valor: number, casas = 1): string {
        return valor.toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: casas });
    }

    /** Porcentagem arredondada, como nos rótulos do modelo (ex.: 50%). */
    function pct(valor: number): string {
        return `${num(valor)}%`;
    }

    function plural(n: number, um: string, varios: string): string {
        return `${n} ${n === 1 ? um : varios}`;
    }

    /** Período do grupo: do início mais cedo ao término mais tarde. */
    function periodo(grupo: GrupoEnquetesAgregado): string {
        const inicios = grupo.enquetes.map((e) => e.datainicio).filter((t) => t > 0);
        const fins = grupo.enquetes.map((e) => e.datafim).filter((t) => t > 0);
        if (!inicios.length && !fins.length) {
            return SEM_DATA;
        }
        const inicio = inicios.length ? Math.min(...inicios) : 0;
        const fim = fins.length ? Math.max(...fins) : 0;
        return `${inicio ? dataCurta(inicio) : SEM_DATA} a ${fim ? dataCurta(fim) : SEM_DATA}`;
    }

    /** Passo "redondo" do eixo para caber em ~8 marcas (0,5, 1, 2, 5, 10...). */
    function passoEixo(maximo: number): number {
        const bruto = Math.max(maximo, 1) / 8;
        const potencia = 10 ** Math.floor(Math.log10(bruto));
        for (const fator of [1, 2, 5, 10]) {
            if (fator * potencia >= bruto) {
                return fator * potencia;
            }
        }
        return 10 * potencia;
    }

    function marcas(maximo: number, passo: number): number[] {
        const lista: number[] = [];
        for (let valor = 0; valor <= maximo + passo / 1000; valor += passo) {
            lista.push(Math.round(valor * 1000) / 1000);
        }
        return lista;
    }

    /** Eixo de 0 a 100% das barras horizontais. */
    const MARCAS_PCT = [0, 20, 40, 60, 80, 100];

    /** Colunas das notas: na escala, sempre de 1 a 10 (as notas sem resposta com 0%). */
    function colunasNotas(pergunta: PerguntaAgregada): Item[] {
        const itens: Item[] = pergunta.distribuicao.map((d) => ({
            rotulo: d.rotulo,
            total: d.total,
            percentual: d.percentual,
        }));
        if (pergunta.tipo !== 'escala10') {
            return itens;
        }
        const porRotulo = new Map(itens.map((i) => [i.rotulo, i]));
        const escala: Item[] = [];
        for (let nota = 1; nota <= 10; nota++) {
            escala.push(porRotulo.get(String(nota)) ?? { rotulo: String(nota), total: 0, percentual: 0 });
            porRotulo.delete(String(nota));
        }
        return [...escala, ...porRotulo.values()];
    }

    /** Topo do eixo vertical em %: o próximo múltiplo de 10 com folga para o rótulo. */
    function topoPct(itens: Item[]): number {
        const maior = Math.max(0, ...itens.map((i) => i.percentual));
        return Math.min(100, Math.max(10, Math.ceil((maior + 5) / 10) * 10));
    }

    function marcasPct(topo: number): number[] {
        return marcas(topo, topo > 60 ? 20 : 10);
    }

    /** Texto de uma resposta escolhida: "as duas respostas foram “X” (100%)". */
    function leituraEscolha(pergunta: PerguntaAgregada): string {
        if (!pergunta.total) {
            return `na questão ${pergunta.numero}, não houve respostas`;
        }
        const maior = Math.max(...pergunta.distribuicao.map((d) => d.total));
        const lideres = pergunta.distribuicao.filter((d) => d.total === maior && maior > 0);
        let texto: string;
        if (lideres.length === 1 && maior === pergunta.total) {
            const quem = pergunta.total === 1 ? 'a única resposta foi'
                : pergunta.total === 2 ? 'as duas respostas foram'
                    : `as ${pergunta.total} respostas foram`;
            texto = `na questão ${pergunta.numero}, ${quem} “${lideres[0].rotulo}” (100%)`;
        } else {
            const nomes = lideres.map((d) => `“${d.rotulo}”`).join(' e ');
            texto = `na questão ${pergunta.numero}, ${lideres.length === 1 ? 'a resposta mais frequente foi' : 'as respostas mais frequentes foram'} ${nomes} (${pct(lideres[0].percentual)} ${lideres.length === 1 ? '' : 'cada, '}${plural(maior, 'resposta', 'respostas')})`;
        }
        if (pergunta.media !== null) {
            texto += `, com média ${num(pergunta.media)}`;
        }
        return texto;
    }

    /** Leitura de um bloco de perguntas de escolha, numa frase por questão. */
    function leituraBloco(perguntas: PerguntaAgregada[]): string {
        const frases = perguntas.map((p) => leituraEscolha(p));
        return frases.map((f, i) => (i === 0 ? f : f.charAt(0).toUpperCase() + f.slice(1))).join('. ') + '.';
    }

    /** Frase das notas: média e onde ficaram as notas. */
    function leituraNotas(pergunta: PerguntaAgregada): string {
        if (!pergunta.total) {
            return 'Não houve respostas para esta pergunta.';
        }
        const com = pergunta.distribuicao.filter((d) => d.total > 0);
        const numeros = com.map((d) => Number(d.rotulo)).filter((n) => Number.isFinite(n));
        let texto = pergunta.media !== null
            ? `A pergunta apresentou média ${num(pergunta.media)}, com ${plural(pergunta.total, 'resposta', 'respostas')}.`
            : `A pergunta recebeu ${plural(pergunta.total, 'resposta', 'respostas')}.`;
        if (com.length === pergunta.total && pergunta.total <= 4) {
            const notas = com.map((d) => d.rotulo);
            texto += pergunta.total === 1
                ? ` A resposta atribuiu nota ${notas[0]}.`
                : ` As notas atribuídas foram ${notas.slice(0, -1).join(', ')} e ${notas[notas.length - 1]}.`;
        }
        if (numeros.length > 1) {
            texto += ` Portanto, 100% das respostas ficaram entre ${num(Math.min(...numeros))} e ${num(Math.max(...numeros))}.`;
        }
        return texto;
    }

    /** Frase das abertas, com as respostas entre aspas. */
    function leituraAbertas(pergunta: PerguntaAgregada): string {
        const textos = pergunta.textos.map((t) => t.trim()).filter((t) => t !== '');
        if (!textos.length) {
            return 'Não foram registradas respostas abertas.';
        }
        const extenso = textos.length === 1 ? 'uma resposta aberta' : textos.length === 2 ? 'duas respostas abertas'
            : `${textos.length} respostas abertas`;
        return `Foram registradas ${extenso}:`;
    }

    /** Subtítulo da parte 2: o tipo e as respostas por questão, quando iguais. */
    function subtitulo(grupo: GrupoEnquetesAgregado): string {
        const tipos = [...new Set(grupo.perguntas.map((p) => p.tipo))];
        const totais = [...new Set(grupo.perguntas.map((p) => p.total))];
        const respostas = totais.length === 1
            ? `${plural(totais[0], 'resposta', 'respostas')} em cada questão`
            : `${plural(grupo.estatisticas.respondidos, 'resposta', 'respostas')} recebidas`;
        const tipo = tipos.length === 1 ? TIPOS[tipos[0]] ?? tipos[0]
            : tipos.includes('likert5') ? 'Escala Likert' : null;
        return tipo ? `${tipo} — ${respostas}` : respostas;
    }

    /**
     * Blocos da parte 2, na ordem das perguntas: as perguntas de escolha
     * seguidas entram num bloco só (com uma leitura comum); as de nota e as
     * abertas viram uma seção cada.
     */
    type Bloco =
        | { tipo: 'escolha'; perguntas: PerguntaAgregada[] }
        | { tipo: 'notas' | 'abertas' | 'outra'; pergunta: PerguntaAgregada };

    function blocos(perguntas: PerguntaAgregada[]): Bloco[] {
        const saida: Bloco[] = [];
        for (const pergunta of perguntas) {
            if (ESCOLHA.includes(pergunta.tipo)) {
                const ultimo = saida[saida.length - 1];
                if (ultimo && ultimo.tipo === 'escolha') {
                    ultimo.perguntas.push(pergunta);
                } else {
                    saida.push({ tipo: 'escolha', perguntas: [pergunta] });
                }
            } else if (NOTAS.includes(pergunta.tipo)) {
                saida.push({ tipo: 'notas', pergunta });
            } else if (ABERTAS.includes(pergunta.tipo)) {
                saida.push({ tipo: 'abertas', pergunta });
            } else {
                saida.push({ tipo: 'outra', pergunta });
            }
        }
        return saida;
    }

    function participacao(grupo: GrupoEnquetesAgregado): { maximo: number; marcas: number[] } {
        const maximo = Math.max(1, grupo.estatisticas.enviados);
        const passo = passoEixo(maximo);
        const topo = Math.ceil(maximo / passo) * passo;
        return { maximo: topo, marcas: marcas(topo, passo) };
    }

    function fracao(parte: number, todo: number): number {
        return todo > 0 ? Math.round((parte / todo) * 1000) / 10 : 0;
    }
</script>

<svelte:head>
    {@html '<style id="gs-ficha-enquetes-pdf-pagina">@page { size: A4 portrait; margin: 14mm; }</style>'}
</svelte:head>

{#each grupos as grupo (grupo.modalidadeid)}
    {@const est = grupo.estatisticas}
    {@const eixo = participacao(grupo)}
    <article class="gs-fe-pdf" aria-label={`Relatório agregado da modalidade ${grupo.modalidade}`}>
        <!-- Parte 1: identificação e participação. -->
        <header class="gs-fe-cabecalho">
            <h1>ACADEMIA DA FORÇA AÉREA</h1>
            <p>DIVISÃO DE ENSINO</p>
            <p>RELATÓRIO AGREGADO DE ENQUETES — VISUALIZAÇÃO GRÁFICA</p>
        </header>

        <dl class="gs-fe-kpis">
            <div><dt>Enviados</dt><dd>{est.enviados}</dd></div>
            <div><dt>Respondidos</dt><dd>{est.respondidos}</dd></div>
            <div><dt>Pendentes</dt><dd>{est.pendentes}</dd></div>
            <div><dt>Taxa de resposta</dt><dd>{num(est.taxa)}%</dd></div>
        </dl>

        <h2 class="gs-fe-secao">Identificação da enquete</h2>
        <table class="gs-fe-id">
            <tbody>
                <tr>
                    <th scope="row">{grupo.enquetes.length === 1 ? 'Título' : 'Enquetes'}</th>
                    <td>
                        {#if grupo.enquetes.length === 1}
                            {grupo.enquetes[0].title}{grupo.enquetes[0].anonima ? ' (anônima)' : ''}
                        {:else}
                            {grupo.enquetes.length} enquetes agregadas (relação abaixo)
                        {/if}
                    </td>
                </tr>
                <tr><th scope="row">Período</th><td>{periodo(grupo)}</td></tr>
                <tr><th scope="row">Modalidade</th><td>{grupo.modalidade}</td></tr>
                <tr><th scope="row">Data de geração do relatório</th><td>{dataCurta(geradoEm)}</td></tr>
            </tbody>
        </table>

        {#if grupo.enquetes.length > 1}
            <table class="gs-fe-id gs-fe-lista">
                <thead>
                    <tr>
                        <th scope="col">Título</th>
                        <th scope="col">Período</th>
                        <th scope="col" class="gs-fe-num">Enviados</th>
                        <th scope="col" class="gs-fe-num">Respondidos</th>
                        <th scope="col" class="gs-fe-num">Taxa</th>
                    </tr>
                </thead>
                <tbody>
                    {#each grupo.enquetes as enquete (enquete.id)}
                        <tr>
                            <td>{enquete.title}{enquete.anonima ? ' (anônima)' : ''}</td>
                            <td>{enquete.datainicio || enquete.datafim
                                ? `${dataCurta(enquete.datainicio)} a ${dataCurta(enquete.datafim)}` : SEM_DATA}</td>
                            <td class="gs-fe-num">{enquete.enviados}</td>
                            <td class="gs-fe-num">{enquete.respondidos}</td>
                            <td class="gs-fe-num">{pct(fracao(enquete.respondidos, enquete.enviados))}</td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        {/if}

        <h2 class="gs-fe-secao">Participação</h2>
        <figure class="gs-fe-grafico">
            <figcaption class="gs-fe-grafico-titulo">
                Participação na enquete — {plural(est.enviados, 'pessoa convidada', 'pessoas convidadas')}
            </figcaption>
            <div class="gs-fe-hbarras gs-fe-hbarras-grande">
                {#each [{ rotulo: 'Pendentes', valor: est.pendentes, classe: 'gs-fe-cor-pendente' },
                    { rotulo: 'Respondidos', valor: est.respondidos, classe: 'gs-fe-cor-principal' }] as barra (barra.rotulo)}
                    <span class="gs-fe-hrotulo">{barra.rotulo}</span>
                    <span class="gs-fe-htrilha">
                        <span class={`gs-fe-hbarra ${barra.classe}`} style:width={`${(barra.valor / eixo.maximo) * 100}%`}></span>
                        <span class="gs-fe-hvalor" style:left={`${(barra.valor / eixo.maximo) * 100}%`}>
                            {barra.valor} ({pct(fracao(barra.valor, est.enviados))})
                        </span>
                    </span>
                {/each}
                <span></span>
                <span class="gs-fe-heixo">
                    {#each eixo.marcas as marca (marca)}
                        <span style:left={`${(marca / eixo.maximo) * 100}%`}>{num(marca)}</span>
                    {/each}
                </span>
            </div>
            <p class="gs-fe-eixo-titulo">Quantidade de participantes</p>
        </figure>
        <p class="gs-fe-texto">
            {grupo.enquetes.length === 1 ? 'A enquete' : 'As enquetes'} {est.respondidos === 1 ? 'recebeu' : 'receberam'}
            {plural(est.respondidos, 'resposta', 'respostas')} de um total de
            {plural(est.enviados, 'pessoa convidada', 'pessoas convidadas')}, correspondendo a uma taxa de resposta
            de {num(est.taxa)}%.
        </p>

        <!-- Parte 2: resultados por pergunta, em página nova. -->
        <section class="gs-fe-resultados" aria-label="Resultados por pergunta">
            <header class="gs-fe-cabecalho">
                <h1>RESULTADOS POR PERGUNTA</h1>
                {#if grupo.perguntas.length}<p>{subtitulo(grupo)}</p>{/if}
            </header>

            {#if grupo.perguntas.length === 0}
                <p class="gs-fe-texto">A modalidade não tem perguntas respondíveis.</p>
            {/if}

            {#each blocos(grupo.perguntas) as bloco, indice (indice)}
                {#if bloco.tipo === 'escolha'}
                    {#each bloco.perguntas as pergunta (pergunta.numero)}
                        <figure class="gs-fe-grafico gs-fe-pergunta">
                            <figcaption class="gs-fe-pergunta-titulo">{pergunta.numero}. {pergunta.enunciado || SEM_DATA}</figcaption>
                            {#if pergunta.distribuicao.length === 0}
                                <p class="gs-fe-texto">Sem respostas.</p>
                            {:else}
                                <div class="gs-fe-hbarras">
                                    {#each pergunta.distribuicao as item (item.rotulo)}
                                        <span class="gs-fe-hrotulo">{item.rotulo}</span>
                                        <span class="gs-fe-htrilha">
                                            <span class="gs-fe-hbarra gs-fe-cor-principal" style:width={`${item.percentual}%`}></span>
                                            {#if item.total > 0}
                                                <span class="gs-fe-hvalor" style:left={`${item.percentual}%`}>{pct(item.percentual)}</span>
                                            {/if}
                                        </span>
                                    {/each}
                                    <span></span>
                                    <span class="gs-fe-heixo">
                                        {#each MARCAS_PCT as marca (marca)}
                                            <span style:left={`${marca}%`}>{marca}%</span>
                                        {/each}
                                    </span>
                                </div>
                            {/if}
                        </figure>
                    {/each}
                    <p class="gs-fe-texto"><strong>Leitura dos resultados:</strong> {leituraBloco(bloco.perguntas)}</p>
                {:else if bloco.tipo === 'notas'}
                    {@const itens = colunasNotas(bloco.pergunta)}
                    {@const topo = topoPct(itens)}
                    <section class="gs-fe-bloco">
                        <h2 class="gs-fe-secao">{bloco.pergunta.enunciado || SEM_DATA}</h2>
                        <figure class="gs-fe-grafico">
                            <figcaption class="gs-fe-grafico-titulo">{bloco.pergunta.numero}. {bloco.pergunta.enunciado || SEM_DATA}</figcaption>
                            {#if itens.length === 0}
                                <p class="gs-fe-texto">Sem respostas.</p>
                            {:else}
                                <div class="gs-fe-vgrafico">
                                    <span class="gs-fe-veixo-titulo">Percentual de respostas</span>
                                    <span class="gs-fe-veixo">
                                        {#each marcasPct(topo) as marca (marca)}
                                            <span style:bottom={`${(marca / topo) * 100}%`}>{marca}</span>
                                        {/each}
                                    </span>
                                    <span class="gs-fe-vcolunas" style:grid-template-columns={`repeat(${itens.length}, 1fr)`}
                                        style:background-size={`100% ${((topo > 60 ? 20 : 10) / topo) * 100}%`}>
                                        {#each itens as item (item.rotulo)}
                                            <span class="gs-fe-vcoluna">
                                                {#if item.total > 0}
                                                    <span class="gs-fe-vvalor" style:bottom={`${(item.percentual / topo) * 100}%`}>{pct(item.percentual)}</span>
                                                {/if}
                                                <span class="gs-fe-vbarra gs-fe-cor-nota" style:height={`${(item.percentual / topo) * 100}%`}></span>
                                            </span>
                                        {/each}
                                    </span>
                                    <span></span>
                                    <span></span>
                                    <span class="gs-fe-vrotulos" style:grid-template-columns={`repeat(${itens.length}, 1fr)`}>
                                        {#each itens as item (item.rotulo)}<span>{item.rotulo}</span>{/each}
                                    </span>
                                </div>
                                <p class="gs-fe-eixo-titulo">
                                    {bloco.pergunta.tipo === 'escala10' ? 'Nota atribuída (escala de 1 a 10)' : 'Valor informado'}
                                </p>
                            {/if}
                        </figure>
                        <p class="gs-fe-texto">{leituraNotas(bloco.pergunta)}</p>
                    </section>
                {:else if bloco.tipo === 'abertas'}
                    {@const textos = bloco.pergunta.textos.map((t) => t.trim()).filter((t) => t !== '')}
                    <section class="gs-fe-bloco">
                        <h2 class="gs-fe-secao">{bloco.pergunta.enunciado || SEM_DATA}</h2>
                        <p class="gs-fe-texto">{leituraAbertas(bloco.pergunta)}</p>
                        {#if textos.length}
                            <ol class="gs-fe-textos">
                                {#each textos as texto, i (i)}<li>“{texto}”</li>{/each}
                            </ol>
                        {/if}
                    </section>
                {:else}
                    <section class="gs-fe-bloco">
                        <h2 class="gs-fe-secao">{bloco.pergunta.numero}. {bloco.pergunta.enunciado || SEM_DATA}</h2>
                        <p class="gs-fe-texto">{plural(bloco.pergunta.total, 'resposta', 'respostas')}.</p>
                    </section>
                {/if}
            {/each}

            <p class="gs-fe-fonte">
                Fonte: Relatório Agregado de Enquetes da Divisão de Ensino, gerado em {dataCurta(geradoEm)}. Os gráficos
                representam os quantitativos e percentuais das respostas registradas.
            </p>
        </section>
    </article>
{/each}

<style>
    /* Cores do kit (o documento fica no <body>, fora do app, mas os tokens são do
       :root); o fallback cobre a impressão sem o tema carregado. */
    .gs-fe-pdf {
        --fe-azul: var(--sys-brand, #003a79);
        --fe-titulo: var(--sys-dark, #1f3b5c);
        --fe-borda: var(--color-base-300, #cdd6e0);
        --fe-fundo: var(--sys-fundo-subtil, #eef2f6);
        --fe-muted: var(--sys-muted, #647487);
        color: var(--sys-texto, #22343a);
        font-family: Arial, 'Liberation Sans', Helvetica, sans-serif;
        font-size: 9.5pt;
        line-height: 1.45;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
    .gs-fe-pdf + .gs-fe-pdf,
    .gs-fe-resultados {
        break-before: page;
    }
    .gs-fe-cabecalho {
        text-align: center;
        margin-bottom: 1rem;
    }
    .gs-fe-cabecalho h1 {
        color: var(--fe-titulo);
        font-size: 17pt;
        font-weight: 700;
        margin: 0 0 0.35rem;
    }
    .gs-fe-cabecalho p {
        color: var(--fe-muted);
        font-size: 9pt;
        margin: 0;
    }
    .gs-fe-kpis {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        border: 1px solid var(--fe-borda);
        margin: 0 1.2rem 1.2rem;
    }
    .gs-fe-kpis > div {
        background: var(--fe-fundo);
        text-align: center;
        padding: 0.4rem;
    }
    .gs-fe-kpis > div + div {
        border-left: 1px solid var(--fe-borda);
    }
    .gs-fe-kpis dt {
        font-weight: 700;
        font-size: 10pt;
    }
    .gs-fe-kpis dd {
        margin: 0;
        font-size: 10.5pt;
    }
    .gs-fe-secao {
        color: var(--fe-titulo);
        font-size: 11pt;
        font-weight: 700;
        margin: 1rem 0 0.4rem;
        break-after: avoid;
    }
    .gs-fe-id {
        width: calc(100% - 1.2rem);
        margin-left: 1.2rem;
        border-collapse: collapse;
        font-size: 8.5pt;
    }
    .gs-fe-id th,
    .gs-fe-id td {
        border: 1px solid var(--fe-borda);
        padding: 0.3rem 0.5rem;
        text-align: left;
        vertical-align: top;
    }
    .gs-fe-id th[scope='row'] {
        background: var(--fe-fundo);
        width: 34%;
    }
    .gs-fe-lista {
        margin-top: 0.5rem;
    }
    .gs-fe-lista thead th {
        background: var(--fe-fundo);
    }
    .gs-fe-lista tr {
        break-inside: avoid;
    }
    .gs-fe-num {
        text-align: right !important;
        white-space: nowrap;
    }
    .gs-fe-texto {
        margin: 0.5rem 0;
    }
    .gs-fe-grafico {
        margin: 0.4rem 0 0.6rem;
        break-inside: avoid;
    }
    .gs-fe-grafico-titulo {
        text-align: center;
        font-size: 10.5pt;
        margin-bottom: 0.4rem;
    }
    .gs-fe-pergunta-titulo {
        font-weight: 700;
        font-size: 8.5pt;
        margin: 0 0 0.3rem 22%;
    }
    .gs-fe-eixo-titulo {
        text-align: center;
        font-size: 8pt;
        margin: 0.2rem 0 0;
    }

    /* Barras horizontais: coluna dos rótulos à direita, trilha com a grade. */
    .gs-fe-hbarras {
        display: grid;
        grid-template-columns: 22% 1fr;
        row-gap: 0.25rem;
        font-size: 8pt;
        padding-right: 1.5rem;
    }
    .gs-fe-hbarras-grande {
        row-gap: 0.6rem;
    }
    .gs-fe-hrotulo {
        align-self: center;
        text-align: right;
        padding-right: 0.5rem;
    }
    .gs-fe-htrilha {
        position: relative;
        height: 1.15rem;
        border-left: 1px solid var(--sys-texto, #22343a);
        background-image: linear-gradient(to right, var(--fe-borda) 1px, transparent 1px);
        background-size: 20% 100%;
    }
    .gs-fe-hbarras-grande .gs-fe-htrilha {
        height: 3.2rem;
        background-size: 12.5% 100%;
    }
    .gs-fe-hbarra {
        position: absolute;
        inset: 0 auto 0 0;
    }
    .gs-fe-hvalor {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        padding-left: 0.4rem;
        white-space: nowrap;
        font-size: 7.5pt;
    }
    .gs-fe-heixo {
        position: relative;
        height: 1rem;
        border-top: 1px solid var(--sys-texto, #22343a);
    }
    .gs-fe-heixo > span {
        position: absolute;
        top: 0.1rem;
        transform: translateX(-50%);
        font-size: 7.5pt;
    }

    /* Colunas das notas: eixo em %, colunas e rótulos embaixo. */
    .gs-fe-vgrafico {
        display: grid;
        grid-template-columns: 1.2rem 2rem 1fr;
        grid-template-rows: 11rem auto;
        font-size: 8pt;
        padding-right: 1.5rem;
    }
    .gs-fe-veixo-titulo {
        writing-mode: vertical-rl;
        transform: rotate(180deg);
        text-align: center;
        font-size: 7.5pt;
    }
    .gs-fe-veixo {
        position: relative;
    }
    .gs-fe-veixo > span {
        position: absolute;
        right: 0.3rem;
        transform: translateY(50%);
        font-size: 7.5pt;
    }
    .gs-fe-vcolunas {
        display: grid;
        column-gap: 0.8rem;
        padding: 0 0.6rem;
        border-left: 1px solid var(--sys-texto, #22343a);
        border-bottom: 1px solid var(--sys-texto, #22343a);
        background-image: linear-gradient(to bottom, var(--fe-borda) 1px, transparent 1px);
    }
    .gs-fe-vcoluna {
        position: relative;
    }
    .gs-fe-vbarra {
        position: absolute;
        inset: auto 0 0 0;
    }
    .gs-fe-vvalor {
        position: absolute;
        left: 50%;
        transform: translate(-50%, -0.2rem);
        font-size: 7.5pt;
        white-space: nowrap;
    }
    .gs-fe-vrotulos {
        display: grid;
        column-gap: 0.8rem;
        padding: 0.15rem 0.6rem 0;
        text-align: center;
    }

    .gs-fe-cor-principal {
        background: var(--fe-azul);
    }
    .gs-fe-cor-pendente {
        background: var(--color-warning, #d9a441);
    }
    .gs-fe-cor-nota {
        background: var(--color-success, #3d8a6f);
    }

    .gs-fe-bloco {
        break-inside: avoid;
    }
    .gs-fe-textos {
        margin: 0 0 0.5rem;
        padding-left: 1.3rem;
    }
    .gs-fe-textos li {
        break-inside: avoid;
    }
    .gs-fe-fonte {
        font-style: italic;
        margin-top: 1.2rem;
    }
</style>
