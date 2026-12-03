<script lang="ts">
    /**
     * Relatório curricular visual de um curso acadêmico (card Relatórios do
     * relatório de cursos), no desenho do modelo `Relatorio_Curricular_Visual.pdf`:
     * painel curricular com os quatro KPIs, identificação do curso (com o
     * projeto pedagógico, o perfil, a turma e a especialidade),
     * organização da matriz (com a % da carga
     * horária por período e por unidade e as avaliações de cada unidade), as unidades didáticas por período com os
     * conteúdos, as avaliações e, no fim, a distribuição dos conteúdos
     * (natureza e tipo, em barras).
     *
     * Somente leitura e sem chamada própria: recebe o mesmo detalhe de
     * `relatorio_curso` que as abas do detalhe usam. Os números saem do servidor
     * (percentuais, carga e totais) — aqui só se agrupa e se formata.
     */
    import { flushSync } from 'svelte';
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { dataCurta, SEM_DATA } from '../../lib/datas';
    import { comAlfa, paletaSeries } from '../../lib/graficos/tema';
    import type { AvaliacaoDoCurso, ConteudoDoCurso, DetalheCursoRelatorio, EmentaDoCurso, UnidadeDoCurso } from '../tipos';

    let { curso }: { curso: DetalheCursoRelatorio } = $props();

    const SEM_PERIODO = 'Sem período';

    /** Horas sem casas quando inteiras (80 h, 37,5 h). */
    function horas(valor: number): string {
        const numero = Number(valor) || 0;
        return `${Number.isInteger(numero) ? numero : numero.toFixed(1).replace('.', ',')} h`;
    }

    function percentual(valor: number): string {
        return `${(Number(valor) || 0).toFixed(1).replace('.', ',')}%`;
    }

    /** Lista legível: "a; b" (ou o marcador de ausente). */
    function lista(valores: string[], separador = '; '): string {
        const limpos = valores.filter((valor) => valor.trim() !== '');
        return limpos.length ? limpos.join(separador) : SEM_DATA;
    }

    function natureza(teoria: boolean, pratica: boolean): string {
        if (teoria && pratica) return 'Te/Pr';
        if (teoria) return 'Te';
        if (pratica) return 'Pr';
        return SEM_DATA;
    }

    function prerequisitos(unidade: UnidadeDoCurso): string {
        return unidade.prerequisitos.length ? unidade.prerequisitos.join('; ') : 'Sem pré-requisito';
    }

    let unidades = $derived(curso.vinculosuc);

    /**
     * Desdobramento de cada unidade em accordion, fechado por padrão (como os
     * accordions dos relatórios). Na impressão todos abrem: `<details>` fechado
     * não imprime o conteúdo, e o `flushSync` garante o DOM aberto antes de o
     * navegador montar a página.
     */
    let abertas = $state(new Set<number>());
    let imprimindo = $state(false);

    /** Accordion dos conteúdos de cada competência do perfil (fechado; aberto na impressão). */
    let competenciasAbertas = $state(new Set<number>());

    function alternarCompetencia(id: number, aberta: boolean): void {
        if (imprimindo || aberta === competenciasAbertas.has(id)) return;
        const proximas = new Set(competenciasAbertas);
        if (aberta) proximas.add(id); else proximas.delete(id);
        competenciasAbertas = proximas;
    }

    function alternarUnidade(id: number, aberta: boolean): void {
        // Os toggles da abertura/fechamento da impressão não mudam a escolha do usuário.
        if (imprimindo || aberta === abertas.has(id)) return;
        const proximas = new Set(abertas);
        if (aberta) proximas.add(id); else proximas.delete(id);
        abertas = proximas;
    }

    /** Avaliações da unidade: pelo id da unidade (ou pelo nome, em dado antigo). */
    function avaliacoesDaUnidade(unidade: UnidadeDoCurso): AvaliacaoDoCurso[] {
        return curso.avaliacoes.filter((avaliacao) => (avaliacao.unidadeids
            ? avaliacao.unidadeids.includes(unidade.unidadecurricularid)
            : avaliacao.unidades.includes(unidade.unidadecurricularnome)));
    }

    /**
     * Ementas do desdobramento, como no Modelo do Design de currículo: as
     * vinculadas às avaliações da unidade; sem avaliação com ementa, as que
     * citam a própria unidade — a unidade não aparece sem conteúdo.
     */
    function ementasDaUnidade(unidade: UnidadeDoCurso, avaliacoes: AvaliacaoDoCurso[]): EmentaDoCurso[] {
        const ids: number[] = [];
        for (const avaliacao of avaliacoes) {
            for (const id of avaliacao.ementaids ?? []) {
                if (!ids.includes(id)) ids.push(id);
            }
        }
        const daAvaliacao = ids
            .map((id) => unidade.ementasdetalhe.find((ementa) => ementa.id === id))
            .filter((ementa): ementa is EmentaDoCurso => Boolean(ementa));
        return daAvaliacao.length ? daAvaliacao : unidade.ementasdetalhe;
    }

    /** Conteúdos curriculares de uma ementa da unidade. */
    function conteudosDaEmenta(unidade: UnidadeDoCurso, ementaid: number) {
        return unidade.conteudosdetalhe.filter((conteudo) => (conteudo.ementaids ?? []).includes(ementaid));
    }
    let nomeCurso = $derived(curso.title || curso.name);

    /**
     * Períodos na ordem do nome (Período_0001, 1º semestre...), com a ordem do
     * currículo dentro de cada um; “Sem período” fica por último.
     */
    let periodos = $derived.by(() => {
        const grupos = new Map<string, UnidadeDoCurso[]>();
        for (const unidade of unidades) {
            const nome = unidade.periodonome || SEM_PERIODO;
            grupos.set(nome, [...(grupos.get(nome) ?? []), unidade]);
        }
        const total = curso.cargahorariatotal || 0;
        return [...grupos.entries()]
            .sort(([a], [b]) => (a === SEM_PERIODO ? 1 : b === SEM_PERIODO ? -1
                : a.localeCompare(b, 'pt-BR', { numeric: true })))
            .map(([nome, itens]) => {
                const carga = itens.reduce((soma, item) => soma + (Number(item.cargahoraria) || 0), 0);
                return { nome, unidades: itens, carga, parcela: total > 0 ? (carga / total) * 100 : 0 };
            });
    });

    /** Avaliações da unidade em texto: "Título (sigla)", separadas por " · ". */
    function textoAvaliacoes(unidade: UnidadeDoCurso): string {
        return avaliacoesDaUnidade(unidade)
            .map((avaliacao) => {
                const nome = avaliacao.title || avaliacao.name;
                return avaliacao.sigla ? `${nome} (${avaliacao.sigla})` : nome;
            })
            .join(' · ');
    }

    /** Fatia da carga horária total do currículo que a unidade ocupa. */
    function parcelaUnidade(unidade: UnidadeDoCurso): number {
        const total = curso.cargahorariatotal || 0;
        return total > 0 ? ((Number(unidade.cargahoraria) || 0) / total) * 100 : 0;
    }

    /** Numeração 01, 02... das unidades na ordem em que aparecem por período. */
    let numeroUnidade = $derived.by(() => {
        const mapa = new Map<number, string>();
        let contador = 0;
        for (const periodo of periodos) {
            for (const unidade of periodo.unidades) {
                contador++;
                mapa.set(unidade.id, String(contador).padStart(2, '0'));
            }
        }
        return mapa;
    });

    let modulos = $derived([...new Set(unidades.map((unidade) => unidade.modulonome).filter(Boolean))]);

    const SEM_CAMPO = 'Sem campo curricular';

    /**
     * Matriz curricular (o desenho da Matriz do Design de currículo): campos
     * curriculares nas linhas, períodos nas colunas e o módulo só na cor da
     * unidade. “Sem campo curricular” e “Sem módulo” entram quando existem.
     */
    let camposMatriz = $derived(
        [...new Set(unidades.map((unidade) => unidade.campo || SEM_CAMPO))]
            .sort((a, b) => (a === SEM_CAMPO ? 1 : b === SEM_CAMPO ? -1
                : a.localeCompare(b, 'pt-BR', { numeric: true }))),
    );

    let modulosOrdenados = $derived(modulos.slice().sort((a, b) => a.localeCompare(b, 'pt-BR', { numeric: true })));
    let haSemModulo = $derived(unidades.some((unidade) => !unidade.modulonome));

    /** Cor de cada módulo pela paleta do tema (nunca hex solto), em ciclo. */
    let coresModulo = $derived.by(() => {
        const paleta = paletaSeries();
        return new Map(modulosOrdenados.map((modulo, indice) => [modulo, paleta[indice % paleta.length]]));
    });

    function estiloModulo(modulo: string): string {
        const cor = coresModulo.get(modulo);
        return cor ? `--gs-cor-modulo: ${cor}; --gs-fundo-modulo: ${comAlfa(cor, 0.1)};` : '';
    }

    function celulaMatriz(campo: string, periodo: string): UnidadeDoCurso[] {
        return unidades.filter((unidade) => (unidade.campo || SEM_CAMPO) === campo
            && (unidade.periodonome || SEM_PERIODO) === periodo);
    }

    /** Nota da carga: igual em todas as unidades ou a média. */
    let notaCarga = $derived.by(() => {
        if (!unidades.length) return 'Sem unidades no currículo';
        const cargas = [...new Set(unidades.map((unidade) => Number(unidade.cargahoraria) || 0))];
        if (cargas.length === 1) return `${horas(cargas[0])} por unidade`;
        return `Média de ${horas(Math.round((curso.cargahorariatotal / unidades.length) * 10) / 10)} por unidade`;
    });

    /** "4 somativas e 1 diagnóstica": contagem por modalidade de avaliação. */
    let notaAvaliacoes = $derived.by(() => {
        const contagem = new Map<string, number>();
        for (const avaliacao of curso.avaliacoes) {
            for (const tipo of avaliacao.tipos.length ? avaliacao.tipos : ['Sem modalidade']) {
                contagem.set(tipo, (contagem.get(tipo) ?? 0) + 1);
            }
        }
        const partes = [...contagem.entries()].map(([tipo, quantidade]) => `${quantidade} ${tipo.toLowerCase()}`);
        if (!partes.length) return 'Nenhuma avaliação';
        return partes.length === 1 ? partes[0] : `${partes.slice(0, -1).join(', ')} e ${partes[partes.length - 1]}`;
    });

    /**
     * Modalidades das unidades didáticas do currículo (o tipo da unidade:
     * Disciplina, Estágio supervisionado...), com a quantidade de cada uma.
     */
    let modalidadesUnidades = $derived.by(() => {
        const contagem = new Map<string, number>();
        for (const unidade of unidades) {
            const tipo = unidade.tiponome || 'Sem modalidade';
            contagem.set(tipo, (contagem.get(tipo) ?? 0) + 1);
        }
        return [...contagem.entries()]
            .map(([nome, quantidade]) => ({ nome, quantidade }))
            .sort((a, b) => b.quantidade - a.quantidade || a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    let notaUnidades = $derived(
        periodos.length === 0 ? 'Sem unidades'
            : periodos.length === 1 ? `Em ${periodos[0].nome}` : `Distribuídas em ${periodos.length} períodos`,
    );

    /** Barras da distribuição; "sem natureza/tipo" só aparece quando existe. */
    let porNatureza = $derived.by(() => {
        const p = curso.percentuais;
        return [
            { rotulo: 'Teóricos (Te)', quantidade: p.teoricos, percentual: p.teoricospercentual },
            { rotulo: 'Práticos (Pr)', quantidade: p.praticos, percentual: p.praticospercentual },
            { rotulo: 'Teórico-práticos (Te/Pr)', quantidade: p.teoricospraticos, percentual: p.teoricospraticospercentual },
            { rotulo: 'Sem natureza', quantidade: p.semnatureza, percentual: p.semnaturezapercentual },
        ].filter((item) => item.rotulo !== 'Sem natureza' || item.quantidade > 0);
    });

    let porTipo = $derived.by(() => {
        const p = curso.percentuais;
        return [
            { rotulo: 'Conceituais', quantidade: p.conceituais, percentual: p.conceituaispercentual },
            { rotulo: 'Procedimentais', quantidade: p.procedimentais, percentual: p.procedimentaispercentual },
            { rotulo: 'Atitudinais', quantidade: p.atitudinais, percentual: p.atitudinaispercentual },
            { rotulo: 'Sem tipo', quantidade: p.semtipo, percentual: p.semtipopercentual },
        ].filter((item) => item.rotulo !== 'Sem tipo' || item.quantidade > 0);
    });

    /**
     * Competências do perfil por competências do curso com a quantidade e a % dos
     * conteúdos curriculares do currículo relacionados com cada uma — as mesmas
     * contas da Matriz do Design de currículo (conteúdos das ementas das unidades
     * do currículo, sem repetir; a % é sobre esse total).
     */
    let competenciasDoPerfil = $derived.by(() => {
        const conteudos = new Map<number, number[]>();
        // Conteúdo → detalhe e as unidades do currículo em que aparece (para o accordion).
        const detalhes = new Map<number, { conteudo: ConteudoDoCurso; unidades: string[] }>();
        for (const unidade of unidades) {
            for (const conteudo of unidade.conteudosdetalhe) {
                conteudos.set(conteudo.id, (conteudo.competenciaids ?? []).map(Number));
                const atual = detalhes.get(conteudo.id) ?? { conteudo, unidades: [] };
                if (!atual.unidades.includes(unidade.unidadecurricularnome)) {
                    atual.unidades.push(unidade.unidadecurricularnome);
                }
                detalhes.set(conteudo.id, atual);
            }
        }
        const total = conteudos.size;
        return (curso.perfil?.competencias ?? [])
            .map((competencia) => {
                const quantidade = [...conteudos.values()].filter((ids) => ids.includes(competencia.id)).length;
                // Conteúdos relacionados à competência e por meio de quais contextos ocupacionais
                // (a competência vem do contexto, não do conteúdo).
                const relacionados = [...detalhes.values()]
                    .map(({ conteudo, unidades: nomes }) => ({
                        id: conteudo.id,
                        title: conteudo.title,
                        unidades: nomes,
                        contextos: (conteudo.contextosdetalhe ?? [])
                            .filter((contexto) => contexto.competenciaids.map(Number).includes(competencia.id))
                            .map((contexto) => contexto.title),
                    }))
                    .filter((item) => item.contextos.length > 0)
                    .sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'));
                return {
                    ...competencia, quantidade, relacionados,
                    percentual: total > 0 ? (quantidade / total) * 100 : 0,
                };
            })
            .sort((a, b) => b.quantidade - a.quantidade || a.title.localeCompare(b.title, 'pt-BR'));
    });

    /** Conteúdos distintos listados nas unidades, para conferir com o total do resumo. */
    let conteudosListados = $derived(
        new Set(unidades.flatMap((unidade) => unidade.conteudosdetalhe.map((conteudo) => conteudo.id))).size,
    );

    let regraNota = $derived(
        (curso.projeto?.regranota ?? [])
            .map((regra) => `${regra.nome || 'Modalidade removida'} — peso ${regra.peso}`)
            .join(' | '),
    );

    /** Identificação do curso: uma linha por campo (campo, informação). */
    let identificacao = $derived.by((): [string, string][] => {
        return [
            ['Tipo', curso.tiponome || SEM_DATA],
            ['Currículo', curso.curriculo?.name || SEM_DATA],
            ['Início do currículo', curso.curriculo?.datainicio ? dataCurta(curso.curriculo.datainicio) : SEM_DATA],
            ['Projeto pedagógico', curso.projeto?.title || curso.projeto?.name || SEM_DATA],
            ['Sigla do PPC', curso.projeto?.sigla || SEM_DATA],
            // Regras do projeto pedagógico logo depois da sigla do PPC.
            ['Regra de avaliação da unidade', !curso.projeto ? SEM_DATA
                : regraNota || 'Sem regra (a nota da unidade é lançada no livro de notas)'],
            ['Frequência de referência', !curso.projeto ? SEM_DATA
                : curso.projeto.frequencia > 0 ? `${curso.projeto.frequencia}%` : 'Sem regra'],
            ['Perfil por competências', curso.perfil?.name || SEM_DATA],
            ['Turma', lista(curso.turmas, ', ')],
            ['Especialidade', lista(curso.especialidades, ', ')],
        ];
    });
</script>

{#snippet barras(titulo: string, itens: { rotulo: string; quantidade: number; percentual: number }[], tom: string)}
    <div class="gs-rc-dist-coluna">
        <h5 class="gs-rc-dist-titulo">{titulo}</h5>
        <ul class="gs-rc-dist-lista">
            {#each itens as item (item.rotulo)}
                <li class="gs-rc-dist-item">
                    <span class="gs-rc-dist-texto">
                        <strong>{item.rotulo}</strong>
                        <span>{item.quantidade} conteúdo(s) • {percentual(item.percentual)}</span>
                    </span>
                    <span class="gs-rc-barra" role="img"
                        aria-label={`${item.rotulo}: ${percentual(item.percentual)}`}>
                        <span class="gs-rc-barra-valor {tom}"
                            style={`width: ${Math.min(100, Math.max(0, Number(item.percentual) || 0))}%`}></span>
                    </span>
                </li>
            {/each}
        </ul>
    </div>
{/snippet}

<svelte:window
    onbeforeprint={() => flushSync(() => { imprimindo = true; })}
    onafterprint={() => { imprimindo = false; }} />

<article class="gs-rc" aria-labelledby="gs-rc-titulo">
    <header class="gs-rc-cabecalho">
        <!-- O título do painel é o nome do curso; o tipo e o currículo ficam abaixo. -->
        <h3 id="gs-rc-titulo">{nomeCurso}</h3>
        {#if curso.tiponome || curso.curriculo?.name}
            <p>{lista([curso.tiponome, curso.curriculo?.name ?? ''], ' | ')}</p>
        {/if}
    </header>

    <section class="gs-rc-kpis" aria-label="Indicadores do curso">
        <div class="gs-rc-kpi">
            <span class="gs-rc-kpi-rotulo">Unidades didáticas</span>
            <strong class="gs-rc-kpi-valor">{curso.totalunidades}</strong>
            <span class="gs-rc-kpi-nota">{notaUnidades}</span>
            {#if modalidadesUnidades.length}
                <ul class="gs-rc-modalidades" aria-label="Modalidades das unidades didáticas">
                    {#each modalidadesUnidades as modalidade (modalidade.nome)}
                        <li>{modalidade.nome}<strong>{modalidade.quantidade}</strong></li>
                    {/each}
                </ul>
            {/if}
        </div>
        <div class="gs-rc-kpi">
            <span class="gs-rc-kpi-rotulo">Carga horária</span>
            <strong class="gs-rc-kpi-valor">{horas(curso.cargahorariatotal)}</strong>
            <span class="gs-rc-kpi-nota">{notaCarga}</span>
        </div>
        <div class="gs-rc-kpi">
            <span class="gs-rc-kpi-rotulo">Avaliações</span>
            <strong class="gs-rc-kpi-valor">{curso.totalavaliacoes}</strong>
            <span class="gs-rc-kpi-nota">{notaAvaliacoes}</span>
        </div>
        <div class="gs-rc-kpi">
            <span class="gs-rc-kpi-rotulo">Turmas</span>
            <strong class="gs-rc-kpi-valor">{curso.turmas.length}</strong>
            <span class="gs-rc-kpi-nota">{lista(curso.turmas, ', ')}</span>
        </div>
    </section>

    <section class="gs-rc-secao" aria-labelledby="gs-rc-identificacao">
        <h4 id="gs-rc-identificacao">Identificação do curso</h4>
        <div class="gs-rc-tabela">
            <Table striped={true} border={false} class="sys-tabela">
                <thead>
                    <tr>
                        <th scope="col">Campo</th>
                        <th scope="col">Informação</th>
                    </tr>
                </thead>
                <tbody>
                    {#each identificacao as [campo, valor] (campo)}
                        <TableBodyRow>
                            <th scope="row">{campo}</th>
                            <td>{valor}</td>
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
    </section>

    <section class="gs-rc-secao" aria-labelledby="gs-rc-matriz">
        <h4 id="gs-rc-matriz">Organização da matriz curricular</h4>
        {#if !unidades.length}
            <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
        {:else}
            {#if modulosOrdenados.length || haSemModulo}
                <ul class="gs-rc-modulos" aria-label="Cores dos módulos">
                    {#each modulosOrdenados as modulo (modulo)}
                        <li style={estiloModulo(modulo)}><span class="gs-rc-cor" aria-hidden="true"></span>{modulo}</li>
                    {/each}
                    {#if haSemModulo}
                        <li><span class="gs-rc-cor gs-rc-cor-neutra" aria-hidden="true"></span>Sem módulo</li>
                    {/if}
                </ul>
            {/if}
            <!-- Matriz: campos curriculares × períodos, com o módulo na cor da unidade. -->
            <div class="gs-rc-tabela gs-rc-matriz">
                <Table striped={true} border={false} class="sys-tabela">
                    <caption class="gs-rc-oculto">Matriz curricular: campos curriculares nas linhas e períodos nas colunas</caption>
                    <thead>
                        <tr>
                            <th scope="col">Campo curricular</th>
                            {#each periodos as periodo (periodo.nome)}
                                <th scope="col">
                                    {periodo.nome}
                                    <span class="gs-rc-pct">{horas(periodo.carga)} • {percentual(periodo.parcela)}</span>
                                </th>
                            {/each}
                        </tr>
                    </thead>
                    <tbody>
                        {#each camposMatriz as campo (campo)}
                            <TableBodyRow>
                                <th scope="row">{campo}</th>
                                {#each periodos as periodo (periodo.nome)}
                                    {@const itens = celulaMatriz(campo, periodo.nome)}
                                    <td>
                                        {#if itens.length === 0}
                                            <span class="sys-muted">{SEM_DATA}</span>
                                        {:else}
                                            <ul class="gs-rc-matriz-unidades">
                                                {#each itens as unidade (unidade.id)}
                                                    <li class="gs-rc-matriz-unidade"
                                                        class:gs-rc-matriz-unidade-cor={!!unidade.modulonome}
                                                        style={estiloModulo(unidade.modulonome)}
                                                        title={unidade.modulonome ? `Módulo: ${unidade.modulonome}` : 'Sem módulo'}>
                                                        <strong>{unidade.unidadecurricularnome}</strong>
                                                        <span class="gs-rc-oculto">
                                                            {unidade.modulonome ? `Módulo: ${unidade.modulonome}` : 'Sem módulo'}
                                                        </span>
                                                        <span>
                                                            {horas(unidade.cargahoraria)} • {percentual(parcelaUnidade(unidade))}
                                                            da carga horária
                                                        </span>
                                                        {#if textoAvaliacoes(unidade)}
                                                            <span class="gs-rc-matriz-pre">
                                                                Avaliações: {textoAvaliacoes(unidade)}
                                                            </span>
                                                        {/if}
                                                        {#if unidade.prerequisitos.length}
                                                            <span class="gs-rc-matriz-pre">
                                                                Pré-requisito: {unidade.prerequisitos.join(', ')}
                                                            </span>
                                                        {/if}
                                                    </li>
                                                {/each}
                                            </ul>
                                        {/if}
                                    </td>
                                {/each}
                            </TableBodyRow>
                        {/each}
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Carga horária</th>
                            {#each periodos as periodo (periodo.nome)}
                                <td>{horas(periodo.carga)} • {percentual(periodo.parcela)}</td>
                            {/each}
                        </tr>
                    </tfoot>
                </Table>
            </div>
            <div class="gs-rc-tabela">
                <Table striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Período</th>
                            <th scope="col">Campo curricular</th>
                            <th scope="col">Módulo</th>
                            <th scope="col">Unidade didática</th>
                            <th scope="col">Carga horária</th>
                            <th scope="col">% da carga horária</th>
                            <th scope="col">Pré-requisitos</th>
                            <th scope="col">Avaliações da unidade didática</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each periodos as periodo (periodo.nome)}
                            {#each periodo.unidades as unidade (unidade.id)}
                                <TableBodyRow>
                                    <td>{periodo.nome}</td>
                                    <td>{unidade.campo || SEM_DATA}</td>
                                    <td>
                                        {#if unidade.modulonome}
                                            <span class="gs-rc-modulo-celula" style={estiloModulo(unidade.modulonome)}>
                                                <span class="gs-rc-cor" aria-hidden="true"></span>{unidade.modulonome}
                                            </span>
                                        {:else}
                                            {SEM_DATA}
                                        {/if}
                                    </td>
                                    <td>{unidade.unidadecurricularnome}</td>
                                    <td>{horas(unidade.cargahoraria)}</td>
                                    <td>{percentual(parcelaUnidade(unidade))}</td>
                                    <td>{prerequisitos(unidade)}</td>
                                    <td>{textoAvaliacoes(unidade) || SEM_DATA}</td>
                                </TableBodyRow>
                            {/each}
                        {/each}
                    </tbody>
                </Table>
            </div>
        {/if}
    </section>

    <section class="gs-rc-secao" aria-labelledby="gs-rc-competencias">
        <h4 id="gs-rc-competencias">Competências do perfil por competências</h4>
        {#if !curso.perfil}
            <p class="sys-vazio">O vínculo do curso não tem perfil por competências.</p>
        {:else if competenciasDoPerfil.length === 0}
            <p class="sys-vazio">O perfil por competências não tem competências.</p>
        {:else}
            <div class="gs-rc-tabela">
                <Table striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Competência</th>
                            <th scope="col">Conteúdos relacionados</th>
                            <th scope="col">% dos conteúdos do currículo</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each competenciasDoPerfil as competencia (competencia.id)}
                            <TableBodyRow>
                                <td>
                                    <strong>{competencia.title}</strong>
                                    {#if competencia.description}
                                        <span class="gs-rc-nota-bloco">{competencia.description}</span>
                                    {/if}
                                    {#if competencia.relacionados.length > 0}
                                        <details class="gs-rc-unidade gs-rc-comp-conteudos"
                                            open={imprimindo || competenciasAbertas.has(competencia.id)}
                                            ontoggle={(evento) => alternarCompetencia(competencia.id, evento.currentTarget.open)}>
                                            <summary class="gs-rc-unidade-resumo">
                                                Conteúdos curriculares relacionados ({competencia.relacionados.length})
                                            </summary>
                                            <ul class="gs-rc-comp-lista"
                                                aria-label={`Conteúdos curriculares relacionados a ${competencia.title}`}>
                                                {#each competencia.relacionados as item (item.id)}
                                                    <li>
                                                        <strong>{item.title}</strong>
                                                        <span class="gs-rc-nota-bloco">
                                                            Por meio de: {item.contextos.join('; ')}
                                                        </span>
                                                        <span class="gs-rc-nota-bloco">
                                                            {item.unidades.length === 1 ? 'Unidade didática' : 'Unidades didáticas'}:
                                                            {item.unidades.join(', ')}
                                                        </span>
                                                    </li>
                                                {/each}
                                            </ul>
                                        </details>
                                    {/if}
                                </td>
                                <td>{competencia.quantidade}</td>
                                <td>
                                    <span class="gs-rc-comp-pct">
                                        <span class="gs-rc-barra gs-rc-comp-barra" role="img"
                                            aria-label={`${competencia.title}: ${percentual(competencia.percentual)}`}>
                                            <span class="gs-rc-barra-valor gs-rc-tom-tipo"
                                                style={`width: ${Math.min(100, competencia.percentual)}%`}></span>
                                        </span>
                                        {percentual(competencia.percentual)}
                                    </span>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
        {/if}
    </section>

    {#each periodos as periodo (periodo.nome)}
        <section class="gs-rc-secao gs-rc-unidades" aria-labelledby={`gs-rc-unidades-${numeroUnidade.get(periodo.unidades[0].id)}`}>
            <h4 id={`gs-rc-unidades-${numeroUnidade.get(periodo.unidades[0].id)}`}>
                Unidades didáticas | {periodo.nome}
            </h4>
            {#each periodo.unidades as unidade (unidade.id)}
                {@const avaliacoesUnidade = avaliacoesDaUnidade(unidade)}
                {@const ementasUnidade = ementasDaUnidade(unidade, avaliacoesUnidade)}
                <!-- Desdobramento da unidade no padrão do Modelo do Design de currículo:
                     dados da unidade, avaliações com as ementas vinculadas e, ementa a
                     ementa, os conteúdos curriculares com tipo, natureza e competências. -->
                <details class="gs-rc-unidade" open={imprimindo || abertas.has(unidade.id)}
                    ontoggle={(evento) => alternarUnidade(unidade.id, evento.currentTarget.open)}>
                    <summary class="gs-rc-unidade-resumo">
                        <h5 class="gs-rc-unidade-titulo">
                            {numeroUnidade.get(unidade.id)} • {unidade.unidadecurricularnome}
                            {#if unidade.unidadesigla}| {unidade.unidadesigla}{/if}
                            | {horas(unidade.cargahoraria)}
                        </h5>
                    </summary>
                    <div class="gs-rc-unidade-corpo">
                        <dl class="gs-rc-dados">
                            <dt>Sigla</dt>
                            <dd>{unidade.unidadesigla || SEM_DATA}</dd>
                            <dt>Tipo de unidade didática</dt>
                            <dd>{unidade.tiponome || SEM_DATA}</dd>
                            <dt>Campo curricular</dt>
                            <dd>{unidade.campo || SEM_DATA}</dd>
                            <dt>Módulo</dt>
                            <dd>{unidade.modulonome || SEM_DATA}</dd>
                            <dt>Período</dt>
                            <dd>{unidade.periodonome || SEM_DATA}</dd>
                            <dt>Carga horária</dt>
                            <dd>{horas(unidade.cargahoraria)}</dd>
                            <dt>Pré-requisitos</dt>
                            <dd>{prerequisitos(unidade)}</dd>
                        </dl>

                        <h6 class="gs-rc-subtitulo">Avaliações da unidade didática</h6>
                        {#if avaliacoesUnidade.length}
                            <div class="gs-rc-tabela">
                                <Table striped={true} border={false} class="sys-tabela"
                                    aria-label={`Avaliações de ${unidade.unidadecurricularnome}`}>
                                    <thead>
                                        <tr>
                                            <th scope="col">Avaliação</th>
                                            <th scope="col">Ementas vinculadas</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each avaliacoesUnidade as avaliacao (avaliacao.id)}
                                            <TableBodyRow>
                                                <td>
                                                    {avaliacao.title || avaliacao.name}{avaliacao.sigla ? ` (${avaliacao.sigla})` : ''}
                                                    {#if avaliacao.tipos.length}
                                                        <span class="gs-rc-nota-bloco">Modalidades: {avaliacao.tipos.join(', ')}</span>
                                                    {/if}
                                                </td>
                                                <td>{lista(avaliacao.ementas, ', ')}</td>
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                        {:else}
                            <p class="sys-muted">Nenhuma avaliação ligada a esta unidade didática.</p>
                        {/if}

                        {#each ementasUnidade as ementa (ementa.id)}
                            {@const conteudosEmenta = conteudosDaEmenta(unidade, ementa.id)}
                            <div class="gs-rc-ementa">
                                <h6 class="gs-rc-subtitulo">Ementa: {ementa.title}</h6>
                                <p class="gs-rc-rotulo">Conteúdos curriculares</p>
                                {#if conteudosEmenta.length}
                                    <div class="gs-rc-tabela">
                                        <Table striped={true} border={false} class="sys-tabela"
                                            aria-label={`Conteúdos de ${ementa.title}`}>
                                            <thead>
                                                <tr>
                                                    <th scope="col">Conteúdo curricular</th>
                                                    <th scope="col">Tipo de conteúdo</th>
                                                    <th scope="col">Natureza do conteúdo</th>
                                                    <th scope="col">Contextos ocupacionais</th>
                                                    <th scope="col">Competências (herdadas)</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {#each conteudosEmenta as conteudo (conteudo.id)}
                                                    <TableBodyRow>
                                                        <td>{conteudo.title}</td>
                                                        <td>{lista(conteudo.tiposconteudo, ', ')}</td>
                                                        <td>{natureza(conteudo.teoria, conteudo.pratica)}</td>
                                                        <td>{lista(conteudo.contextos ?? [])}</td>
                                                        <td>{lista(conteudo.competencias)}</td>
                                                    </TableBodyRow>
                                                {/each}
                                            </tbody>
                                        </Table>
                                    </div>
                                {:else}
                                    <p class="sys-vazio">Nenhum conteúdo curricular nesta ementa.</p>
                                {/if}
                            </div>
                        {:else}
                            <p class="sys-muted">Nenhuma ementa nesta unidade didática.</p>
                        {/each}
                    </div>
                </details>
            {/each}
        </section>
    {/each}

    <section class="gs-rc-secao" aria-labelledby="gs-rc-avaliacoes">
        <h4 id="gs-rc-avaliacoes">Plano de avaliação</h4>
        {#if curso.avaliacoes.length}
            <div class="gs-rc-tabela">
                <Table striped={true} border={false} class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Identificação</th>
                            <th scope="col">Código</th>
                            <th scope="col">Modalidade</th>
                            <th scope="col">Unidade</th>
                            <th scope="col">Ementas</th>
                            <th scope="col">Quiz</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each curso.avaliacoes as avaliacao (avaliacao.id)}
                            <TableBodyRow>
                                <td>{avaliacao.title || avaliacao.name}</td>
                                <td>{avaliacao.sigla || SEM_DATA}</td>
                                <td>{lista(avaliacao.tipos, ', ')}</td>
                                <td>{lista(avaliacao.unidades)}</td>
                                <td>{lista(avaliacao.ementas)}</td>
                                <td>{lista(avaliacao.quizzes)}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
        {:else}
            <p class="sys-vazio">Nenhuma avaliação ligada às unidades do currículo.</p>
        {/if}
    </section>

    <section class="gs-rc-secao" aria-labelledby="gs-rc-distribuicao">
        <h4 id="gs-rc-distribuicao">Distribuição dos conteúdos curriculares</h4>
        <div class="gs-rc-dist">
            {@render barras('Por natureza', porNatureza, 'gs-rc-tom-natureza')}
            {@render barras('Por tipo', porTipo, 'gs-rc-tom-tipo')}
        </div>
    </section>

    {#if conteudosListados !== curso.percentuais.total}
        <p class="gs-rc-nota gs-rc-observacao">
            <strong>Observação de consistência:</strong> o resumo informa {curso.percentuais.total} conteúdo(s)
            curricular(es) e as unidades listam {conteudosListados}. Confira as ementas e os conteúdos do
            currículo antes de usar o total como indicador oficial.
        </p>
    {/if}
</article>

<style>
    .gs-rc {
        display: grid;
        gap: 1.5rem;
        color: var(--sys-texto);
    }
    .gs-rc-cabecalho h3 {
        margin: 0;
        font-size: 1.9rem;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--sys-dark);
        letter-spacing: 0.01em;
    }
    .gs-rc-cabecalho p {
        margin: 0.2rem 0 0;
        color: var(--sys-muted);
    }
    .gs-rc-kpis {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr));
        gap: 0.9rem;
    }
    .gs-rc-kpi {
        display: grid;
        gap: 0.5rem;
        padding: 0.9rem 1rem;
        background: var(--sys-fundo-subtil);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-rc-kpi-rotulo {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-rc-kpi-valor {
        font-size: 1.9rem;
        line-height: 1.1;
        color: var(--sys-dark);
    }
    .gs-rc-kpi-nota {
        font-size: 0.75rem;
        color: var(--sys-muted);
    }
    /* Modalidades das unidades no card de indicadores: uma pílula por modalidade. */
    .gs-rc-modalidades {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    .gs-rc-modalidades li {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.1rem 0.5rem;
        font-size: 0.72rem;
        color: var(--sys-texto);
        background: var(--sys-superficie);
        border: 1px solid var(--color-base-300);
        border-radius: 999px;
    }
    .gs-rc-modalidades strong {
        color: var(--sys-dark);
    }
    .gs-rc-secao {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
    }
    .gs-rc-secao h4 {
        margin: 0;
        font-size: 1.35rem;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--sys-dark);
    }
    .gs-rc-nota {
        margin: 0;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }
    .gs-rc-observacao strong {
        color: var(--sys-texto);
    }
    .gs-rc-tabela {
        min-width: 0;
        overflow-x: auto;
    }
    /* Cabeçalho das tabelas na faixa azul-marinho do modelo. */
    .gs-rc-tabela :global(thead th) {
        background: var(--sys-dark);
        color: var(--sys-superficie);
        font-size: 0.75rem;
        font-weight: 700;
        text-align: left;
    }
    .gs-rc-tabela :global(th),
    .gs-rc-tabela :global(td) {
        padding: 0.45rem 0.65rem;
        font-size: 0.8rem;
        vertical-align: top;
    }
    .gs-rc-tabela :global(tbody th) {
        font-weight: 400;
        text-align: left;
    }
    /* Matriz curricular: o mesmo desenho da Matriz do Design de currículo. */
    .gs-rc-modulos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.9rem;
        font-size: 0.75rem;
    }
    .gs-rc-cor {
        display: inline-block;
        width: 0.75rem;
        height: 0.75rem;
        margin-right: 0.35rem;
        vertical-align: -0.1rem;
        border-radius: 2px;
        background: var(--gs-cor-modulo);
    }
    .gs-rc-cor-neutra {
        background: transparent;
        border: 1px solid var(--color-base-300);
    }
    .gs-rc-matriz :global(table) {
        table-layout: fixed;
        min-width: 40rem;
    }
    /* Primeira coluna (Campo curricular) com largura fixa mínima. Com
       `table-layout: fixed` a largura vem da primeira linha (o cabeçalho): ela
       precisa estar no `th` do thead também, senão a coluna divide o espaço com
       os períodos. O nome longo quebra dentro da coluna. */
    .gs-rc-matriz :global(tr > :first-child) {
        width: 8rem;
        min-width: 8rem;
        max-width: 8rem;
        overflow-wrap: anywhere;
        hyphens: auto;
    }
    .gs-rc-matriz :global(tbody th) {
        background: var(--sys-fundo-subtil);
        border-right: 1px solid var(--color-base-300);
    }
    .gs-rc-matriz :global(tbody td) {
        border-right: 1px solid var(--color-base-300);
        border-top: 1px solid var(--color-base-300);
    }
    .gs-rc-matriz :global(tfoot th),
    .gs-rc-matriz :global(tfoot td) {
        font-weight: 700;
        background: var(--sys-fundo-subtil);
        border-top: 2px solid var(--color-base-300);
    }
    .gs-rc-matriz-unidades {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.35rem;
    }
    .gs-rc-matriz-unidade {
        display: grid;
        gap: 0.1rem;
        padding: 0.3rem 0.4rem;
        border-left: 4px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-rc-matriz-unidade-cor {
        border-left-color: var(--gs-cor-modulo);
        background: var(--gs-fundo-modulo);
    }
    .gs-rc-comp-pct {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        white-space: nowrap;
    }
    .gs-rc-comp-barra {
        width: 8rem;
        height: 0.7rem;
    }
    .gs-rc-pct {
        display: block;
        font-size: 0.7rem;
        font-weight: 400;
        opacity: 0.85;
    }
    .gs-rc-matriz-pre {
        font-size: 0.7rem;
        color: var(--sys-muted);
    }
    .gs-rc-modulo-celula {
        white-space: nowrap;
    }
    /* Texto só para o leitor de tela: a cor do módulo não é o único sinal. */
    .gs-rc-oculto {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }
    .gs-rc-dist {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
        gap: 1.25rem 2.5rem;
        padding: 1rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-rc-dist-titulo {
        margin: 0 0 0.5rem;
        font-size: 1rem;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--sys-brand);
    }
    .gs-rc-dist-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.55rem;
    }
    .gs-rc-dist-item {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        gap: 1rem;
        align-items: center;
    }
    .gs-rc-dist-texto {
        display: grid;
        font-size: 0.8rem;
    }
    .gs-rc-dist-texto span {
        color: var(--sys-muted);
    }
    .gs-rc-barra {
        display: block;
        height: 1.15rem;
        background: var(--sys-fundo-subtil);
    }
    .gs-rc-barra-valor {
        display: block;
        height: 100%;
    }
    .gs-rc-tom-natureza {
        background: var(--color-success);
    }
    .gs-rc-tom-tipo {
        background: var(--sys-brand);
    }
    .gs-rc-unidade {
        margin-top: 0.4rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-rc-unidade-resumo {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.6rem 0.8rem;
        cursor: pointer;
        list-style: none;
    }
    .gs-rc-comp-conteudos {
        margin-top: 0.5rem;
    }
    .gs-rc-comp-conteudos > .gs-rc-unidade-resumo {
        padding: 0.4rem 0.6rem;
        font-size: 0.85rem;
        font-weight: 600;
        color: var(--sys-brand);
    }
    .gs-rc-comp-lista {
        display: grid;
        gap: 0.45rem;
        margin: 0;
        padding: 0 0.8rem 0.6rem 1.8rem;
        font-size: 0.85rem;
    }
    .gs-rc-unidade-resumo::-webkit-details-marker {
        display: none;
    }
    /* Seta do accordion: aponta para a direita fechado e gira ao abrir. */
    .gs-rc-unidade-resumo::before {
        content: '';
        flex: none;
        width: 0.5rem;
        height: 0.5rem;
        border-right: 2px solid var(--sys-brand);
        border-bottom: 2px solid var(--sys-brand);
        transform: rotate(-45deg);
        transition: transform 0.15s ease;
    }
    .gs-rc-unidade[open] > .gs-rc-unidade-resumo::before {
        transform: rotate(45deg);
    }
    .gs-rc-unidade-resumo:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-rc-unidade[open] > .gs-rc-unidade-resumo {
        border-bottom: 1px solid var(--color-base-300);
    }
    .gs-rc-unidade-corpo {
        display: grid;
        gap: 0.4rem;
        padding: 0.6rem 0.8rem 0.8rem;
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-rc-unidade-resumo::before {
            transition: none;
        }
    }
    .gs-rc-dados {
        display: grid;
        grid-template-columns: minmax(9rem, 14rem) minmax(0, 1fr);
        gap: 0.25rem 0.75rem;
        margin: 0;
        font-size: 0.85rem;
    }
    .gs-rc-dados dt {
        font-weight: 600;
        color: var(--sys-muted);
    }
    .gs-rc-dados dd {
        margin: 0;
        overflow-wrap: anywhere;
    }
    .gs-rc-subtitulo {
        margin: 0.6rem 0 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-rc-rotulo {
        margin: 0;
        font-size: 0.8rem;
        font-weight: 650;
        color: var(--sys-muted);
    }
    .gs-rc-nota-bloco {
        display: block;
        font-size: 0.75rem;
        color: var(--sys-muted);
    }
    .gs-rc-ementa {
        display: grid;
        gap: 0.35rem;
        margin-top: 0.4rem;
        padding-top: 0.5rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-rc-unidade-titulo {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--sys-brand);
    }

    @media (max-width: 600px) {
        .gs-rc-dados {
            grid-template-columns: 1fr;
        }
        .gs-rc-dist-item {
            grid-template-columns: 1fr;
            gap: 0.25rem;
        }
    }

    @media print {
        .gs-rc-kpi,
        .gs-rc-dist,
        .gs-rc-barra-valor,
        .gs-rc-cor,
        .gs-rc-matriz-unidade-cor,
        .gs-rc-tabela :global(thead th) {
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
        .gs-rc-unidades {
            break-before: page;
        }
        .gs-rc-dados,
        .gs-rc-kpis,
        .gs-rc-dist {
            break-inside: avoid;
        }
        .gs-rc-tabela {
            overflow: visible;
        }
        .gs-rc-unidade-resumo::before {
            display: none;
        }
        .gs-rc-matriz :global(table) {
            min-width: 0;
        }
    }
</style>
