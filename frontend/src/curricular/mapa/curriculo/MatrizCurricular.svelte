<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Matriz curricular acadêmica: tabela com os **campos curriculares nas
     * linhas** e os **períodos nas colunas**, cada célula com as unidades
     * didáticas do vínculo, a carga horária e os pré-requisitos de cada uma. O
     * **módulo** não é linha: aparece só pela cor da unidade (com a legenda).
     *
     * A matriz mostra **um currículo por vez**, escolhido pelo **curso
     * acadêmico**: o seletor lê `curso_listar` (os vínculos do curso dão o
     * currículo) e, quando o curso tem mais de um currículo, aparece o seletor
     * do currículo. Só os vínculos ligados ao currículo escolhido entram.
     *
     * Lê os mesmos nós e arestas do Design do currículo (nada é gravado aqui):
     * o vínculo aponta para o período e para o módulo (arestas pai → filho) e o
     * grafo de pré-requisitos liga uma unidade à que a exige. É somente leitura,
     * feita para consulta e impressão — a edição continua no Mapa.
     */
    import { onMount } from 'svelte';
    import type { ArestaMapa } from '../tipos';
    import { operationApi } from '../../../lib/api';
    import type { ConfigApp } from '../../../lib/mount';
    import type { Competencia, Opcao, Perfil } from '../../../lib/types';
    import type { ElementoCurricular, Ementa } from '../../types';
    import SeletorUnico from '../../../gestao/SeletorUnico.svelte';
    import type { NoCurriculoMapa } from './tipos';
    import Selo from '../../../lib/ui/Selo.svelte';
    import { comAlfa, paletaSeries } from '../../../lib/graficos/tema';

    let {
        config,
        nos,
        arestas,
        campos = [],
    }: {
        config: ConfigApp;
        nos: NoCurriculoMapa[];
        /** Arestas do mapa: vínculo → módulo, vínculo → período e pré-requisitos. */
        arestas: ArestaMapa[];
        /** Campos curriculares cadastrados (o vínculo guarda o `campoid`). */
        campos?: { id: number; title: string }[];
    } = $props();

    /** Ordena pelo nome do registro (Período_0001, Módulo_0002...). */
    function porNome(a: NoCurriculoMapa, b: NoCurriculoMapa): number {
        return a.nome.localeCompare(b.nome, 'pt-BR');
    }

    /** Unidade de uma célula: nome, carga horária e pré-requisitos. */
    interface Celula {
        chave: string;
        nome: string;
        carga: string;
        moduloid: string;
        prerequisitos: string[];
    }

    interface Coluna {
        chave: string;
        nome: string;
    }

    interface Linha {
        chave: string;
        nome: string;
    }

    /** Curso acadêmico e vínculo do curso, só o que o seletor usa. */
    interface CursoLista {
        id: number;
        title?: string;
        code?: string;
        sigla?: string;
    }
    interface VinculoCurso {
        cursoid: number;
        curriculoid: number;
        curriculonome?: string;
        projetonome?: string;
        perfilid?: number;
        perfilnome?: string;
    }

    // Competências do perfil por competências do curso e os conteúdos do
    // currículo que se relacionam com cada uma (cadastros de competências e de
    // unidades, lidos uma vez).
    let competencias = $state<Competencia[]>([]);
    let perfis = $state<Perfil[]>([]);
    let ementas = $state<Ementa[]>([]);
    let elementos = $state<ElementoCurricular[]>([]);
    let erroCompetencias = $state('');

    let carregandoCursos = $state(true);
    let erroCursos = $state('');
    let cursos = $state<CursoLista[]>([]);
    let vinculosCurso = $state<VinculoCurso[]>([]);
    let cursoId = $state(0);
    let curriculoId = $state(0);

    onMount(async () => {
        const [r, rc, ru] = await Promise.all([
            operationApi<{ cursos?: CursoLista[]; vinculos?: VinculoCurso[] }>(
                config.apiUrl, config.sesskey, 'curso_listar'),
            operationApi<{ competencias?: Competencia[]; perfis?: Perfil[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar'),
            operationApi<{ ementas?: Ementa[]; elementos?: ElementoCurricular[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        carregandoCursos = false;
        if (rc.ok && ru.ok) {
            competencias = rc.competencias ?? [];
            perfis = rc.perfis ?? [];
            ementas = ru.ementas ?? [];
            elementos = ru.elementos ?? [];
        } else {
            erroCompetencias = (!rc.ok ? rc.error : !ru.ok ? ru.error : '')
                || 'Não foi possível carregar as competências.';
        }
        if (!r.ok) {
            erroCursos = r.error ?? 'Não foi possível carregar os cursos.';
            return;
        }
        cursos = r.cursos ?? [];
        vinculosCurso = (r.vinculos ?? []).filter((v) => Number(v.curriculoid) > 0);
        // Um curso só: já entra escolhido.
        if (opcoesCursos.length === 1) escolherCurso(opcoesCursos[0].id);
    });

    /** Currículos de cada curso, pelos vínculos do curso (sem repetir). */
    let curriculosPorCurso = $derived.by(() => {
        const mapa = new Map<number, Map<number, string>>();
        for (const vinculo of vinculosCurso) {
            const cursoid = Number(vinculo.cursoid);
            const curriculoid = Number(vinculo.curriculoid);
            const lista = mapa.get(cursoid) ?? new Map<number, string>();
            const noCurriculo = nos.find((no) => no.entidade === 'curriculo' && no.id === curriculoid);
            lista.set(curriculoid, noCurriculo?.nome || vinculo.curriculonome || `Currículo ${curriculoid}`);
            mapa.set(cursoid, lista);
        }
        return mapa;
    });

    /** Só os cursos com currículo no vínculo; o rótulo leva a sigla quando há. */
    let opcoesCursos = $derived<Opcao[]>(
        cursos
            .filter((curso) => curriculosPorCurso.has(Number(curso.id)))
            .map((curso) => {
                const nome = curso.title || curso.code || `Curso ${curso.id}`;
                return { id: Number(curso.id), nome: curso.sigla ? `${nome} (${curso.sigla})` : nome };
            })
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')),
    );

    let opcoesCurriculos = $derived<Opcao[]>(
        [...(curriculosPorCurso.get(cursoId)?.entries() ?? [])]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')),
    );

    /** Trocar o curso escolhe o primeiro currículo dele (o seletor aparece com mais de um). */
    function escolherCurso(id: number): void {
        cursoId = id;
        const ids = [...(curriculosPorCurso.get(id)?.keys() ?? [])];
        curriculoId = ids.length > 0
            ? (opcoesCurriculos.find((opcao) => ids.includes(opcao.id))?.id ?? ids[0])
            : 0;
    }

    let nomeCurriculo = $derived(opcoesCurriculos.find((opcao) => opcao.id === curriculoId)?.nome ?? '');

    /** Vínculos do currículo escolhido: as arestas currículo → vínculo do mapa. */
    let chavesDoCurriculo = $derived.by(() => {
        const curriculo = nos.find((no) => no.entidade === 'curriculo' && no.id === curriculoId);
        if (!curriculo) return new Set<string>();
        return new Set(arestas.filter((aresta) => aresta.de === curriculo.chave).map((aresta) => aresta.para));
    });

    /** Perfis por competências do curso no currículo escolhido (vínculos do curso). */
    let perfisDoCurso = $derived.by(() => {
        const ids = [...new Set(vinculosCurso
            .filter((v) => Number(v.cursoid) === cursoId && Number(v.curriculoid) === curriculoId)
            .map((v) => Number(v.perfilid ?? 0))
            .filter((id) => id > 0))];
        return ids
            .map((id) => perfis.find((perfil) => Number(perfil.id) === id))
            .filter((perfil): perfil is Perfil => Boolean(perfil));
    });

    /**
     * Conteúdos curriculares do currículo: unidades dos vínculos do currículo →
     * ementas que citam essas unidades → conteúdos dessas ementas (sem repetir).
     */
    let conteudosDoCurriculo = $derived.by(() => {
        const unidadeids = new Set(nos
            .filter((no) => no.entidade === 'vinculo' && chavesDoCurriculo.has(no.chave))
            .map((no) => Number(no.unidadecurricularid ?? 0))
            .filter((id) => id > 0));
        const ementaids = new Set(ementas
            .filter((ementa) => ementa.unidadecurricularids.some((id) => unidadeids.has(Number(id))))
            .map((ementa) => Number(ementa.id)));
        return elementos.filter((elemento) => elemento.ementaids.some((id) => ementaids.has(Number(id))));
    });

    /** Competências do perfil com a quantidade e a % dos conteúdos do currículo ligados a cada uma. */
    let competenciasDoPerfil = $derived.by(() => {
        const total = conteudosDoCurriculo.length;
        const ids = [...new Set(perfisDoCurso.flatMap((perfil) => perfil.competenciaids.map(Number)))];
        return ids.map((id) => {
            const competencia = competencias.find((item) => Number(item.id) === id);
            const quantidade = conteudosDoCurriculo
                .filter((elemento) => elemento.competenciaids.map(Number).includes(id)).length;
            return {
                id,
                nome: competencia?.title || competencia?.name || `Competência ${id}`,
                descricao: competencia?.description ?? '',
                quantidade,
                percentual: total > 0 ? (quantidade / total) * 100 : 0,
            };
        }).sort((a, b) => b.quantidade - a.quantidade || a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    function formatarPercentual(valor: number): string {
        return `${valor.toFixed(1).replace('.', ',')}%`;
    }

    let periodos = $derived(nos.filter((no) => no.entidade === 'periodo').slice().sort(porNome));
    let modulos = $derived(nos.filter((no) => no.entidade === 'modulo').slice().sort(porNome));

    /**
     * Situação de cada vínculo, resolvida pelas arestas: o período e o módulo a
     * que ele pertence (chave vazia = sem vínculo) e os nomes das unidades que
     * são pré-requisito dele.
     */
    let todosVinculos = $derived.by(() => {
        const porChave = new Map(nos.map((no) => [no.chave, no]));
        const periodoDe = new Map<string, string>();
        const moduloDe = new Map<string, string>();
        const prerequisitosDe = new Map<string, NoCurriculoMapa[]>();

        for (const aresta of arestas) {
            const de = porChave.get(aresta.de);
            const para = porChave.get(aresta.para);
            if (!de || !para) continue;
            if (de.entidade === 'vinculo' && para.entidade === 'periodo') {
                periodoDe.set(de.chave, para.chave);
            } else if (de.entidade === 'vinculo' && para.entidade === 'modulo') {
                moduloDe.set(de.chave, para.chave);
            } else if (de.entidade === 'vinculo' && para.entidade === 'vinculo') {
                const lista = prerequisitosDe.get(para.chave) ?? [];
                lista.push(de);
                prerequisitosDe.set(para.chave, lista);
            }
        }

        return nos
            .filter((no) => no.entidade === 'vinculo')
            .map((no) => ({
                chave: no.chave,
                nome: no.nome,
                carga: (no.cargahoraria ?? '').trim(),
                periodoid: periodoDe.get(no.chave) ?? '',
                moduloid: moduloDe.get(no.chave) ?? '',
                campoid: Number(no.campoid ?? 0) || 0,
                prerequisitos: (prerequisitosDe.get(no.chave) ?? [])
                    .map((item) => item.nome)
                    .sort((a, b) => a.localeCompare(b, 'pt-BR')),
            }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    let vinculos = $derived(todosVinculos.filter((vinculo) => chavesDoCurriculo.has(vinculo.chave)));

    /** Módulos da legenda: só os que aparecem no currículo escolhido. */
    let modulosUsados = $derived(modulos.filter((modulo) => vinculos.some((vinculo) => vinculo.moduloid === modulo.chave)));

    /**
     * Cor de cada módulo: a paleta do tema (tokens `--sys-*`/`--color-*`, nunca
     * hex solto), repetida em ciclo quando há mais módulos que cores. As
     * unidades da matriz levam a cor do módulo delas; “Sem módulo” fica neutro.
     */
    let coresModulo = $derived.by(() => {
        const paleta = paletaSeries();
        return new Map(modulos.map((modulo, indice) => [modulo.chave, paleta[indice % paleta.length]]));
    });

    /** Estilo inline da unidade: barra à esquerda e fundo claro na cor do módulo. */
    function estiloModulo(moduloid: string): string {
        const cor = coresModulo.get(moduloid);
        return cor ? `--gs-cor-modulo: ${cor}; --gs-fundo-modulo: ${comAlfa(cor, 0.1)};` : '';
    }

    /** Colunas: os períodos usados pelo currículo, na ordem do nome, mais “Sem período” quando preciso. */
    let colunas = $derived.by((): Coluna[] => {
        const lista: Coluna[] = periodos
            .filter((periodo) => vinculos.some((vinculo) => vinculo.periodoid === periodo.chave))
            .map((periodo) => ({ chave: periodo.chave, nome: periodo.nome }));
        if (vinculos.some((vinculo) => vinculo.periodoid === '')) {
            lista.push({ chave: '', nome: 'Sem período' });
        }
        return lista;
    });

    /**
     * Linhas: os campos curriculares na ordem do título, mais “Sem campo
     * curricular” quando há vínculo sem campo (ou com um campo que não está
     * mais no cadastro). A chave da linha é o id do campo; '0' = sem campo.
     */
    let conhecidos = $derived(new Set(campos.map((campo) => Number(campo.id))));

    let linhas = $derived.by((): Linha[] => {
        const lista: Linha[] = campos
            .slice()
            .sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'))
            .map((campo) => ({ chave: String(campo.id), nome: campo.title }));
        if (vinculos.some((vinculo) => !conhecidos.has(vinculo.campoid))) {
            lista.push({ chave: '0', nome: 'Sem campo curricular' });
        }
        return lista;
    });

    /** Linha do vínculo: o campo dele, ou “sem campo” quando o id não existe. */
    function linhaDe(campoid: number): string {
        return conhecidos.has(campoid) ? String(campoid) : '0';
    }

    /** Unidades de uma célula (campo × período), na ordem do nome, com o módulo para a cor. */
    function celula(campoid: string, periodoid: string): Celula[] {
        return vinculos
            .filter((vinculo) => linhaDe(vinculo.campoid) === campoid && vinculo.periodoid === periodoid)
            .map((vinculo) => ({
                chave: vinculo.chave,
                nome: vinculo.nome,
                carga: vinculo.carga,
                moduloid: vinculo.moduloid,
                prerequisitos: vinculo.prerequisitos,
            }));
    }

    /** Carga horária somada de uma coluna (período). */
    function total(periodoid: string): number {
        return vinculos
            .filter((vinculo) => vinculo.periodoid === periodoid)
            .reduce((soma, vinculo) => soma + (parseFloat(vinculo.carga) || 0), 0);
    }

    /** Há unidade sem módulo? Entra na legenda como neutra. */
    let haSemModulo = $derived(vinculos.some((vinculo) => vinculo.moduloid === ''));

    /** Nome do módulo da unidade (dica e texto do leitor de tela: a cor sozinha não basta). */
    function nomeModulo(moduloid: string): string {
        const modulo = modulos.find((item) => item.chave === moduloid);
        return modulo ? `Módulo: ${modulo.nome}` : 'Sem módulo';
    }

    /** Carga da célula, no mesmo formato do vínculo (sem casas quando inteira). */
    function formatarCarga(valor: number): string {
        return Number.isInteger(valor) ? String(valor) : valor.toFixed(1).replace('.', ',');
    }
</script>

<div class="gs-matriz-filtros-curso">
    {#if carregandoCursos}
        <p class="sys-muted" role="status" aria-busy="true">Carregando os cursos…</p>
    {:else if erroCursos}
        <p class="sys-vazio" role="alert">{erroCursos}</p>
    {:else}
        <SeletorUnico rotulo="Curso acadêmico" opcoes={opcoesCursos} bind:selecionado={cursoId}
            aoEscolher={escolherCurso} placeholder="Selecione o curso"
            textoVazio="Nenhum curso com currículo no vínculo do curso." />
        {#if opcoesCurriculos.length > 1}
            <SeletorUnico rotulo="Currículo" opcoes={opcoesCurriculos} bind:selecionado={curriculoId}
                placeholder="Selecione o currículo" textoVazio="Nenhum currículo no vínculo do curso." />
        {/if}
    {/if}
</div>

{#if carregandoCursos || erroCursos}
    <!-- Sem cursos ainda: a mensagem fica no bloco do seletor. -->
{:else if cursoId <= 0 || curriculoId <= 0}
    <p class="sys-vazio">Selecione o curso acadêmico para ver a matriz do currículo dele.</p>
{:else if vinculos.length === 0}
    <p class="sys-vazio">
        O currículo {nomeCurriculo} não tem unidades vinculadas. Associe unidades a módulos e
        períodos no Mapa para ver a matriz.
    </p>
{:else}
    <!-- A tabela rola na horizontal em telas estreitas: a região recebe foco para
         o teclado rolar o conteúdo (mesmo padrão do mapa do fluxo). -->
    <!-- svelte-ignore a11y_no_noninteractive_tabindex -->
    <div class="gs-matriz" role="region" aria-label="Matriz curricular" tabindex="0">
        <p class="sys-muted gs-matriz-dica">
            Campos curriculares nas linhas, períodos nas colunas; a cor de cada unidade indica o
            módulo dela. Cada unidade mostra a carga horária e os pré-requisitos; a edição continua
            no Mapa.
        </p>
        {#if modulosUsados.length > 0 || haSemModulo}
            <ul class="gs-matriz-modulos" aria-label="Cores dos módulos">
                {#each modulosUsados as modulo (modulo.chave)}
                    <li style={estiloModulo(modulo.chave)}>
                        <span class="gs-matriz-cor" aria-hidden="true"></span>{modulo.nome}
                    </li>
                {/each}
                {#if haSemModulo}
                    <li><span class="gs-matriz-cor gs-matriz-cor-neutra" aria-hidden="true"></span>Sem módulo</li>
                {/if}
            </ul>
        {/if}
        <Table hoverable={true} striped={true} border={false} class="sys-tabela gs-matriz-tabela">
            <caption class="gs-matriz-legenda">Matriz curricular — {nomeCurriculo}</caption>
            <thead>
                <tr>
                    <th scope="col">Campo curricular</th>
                    {#each colunas as coluna (coluna.chave)}
                        <th scope="col">{coluna.nome}</th>
                    {/each}
                </tr>
            </thead>
            <tbody>
                {#each linhas as linha (linha.chave)}
                    <TableBodyRow>
                        <th scope="row">{linha.nome}</th>
                        {#each colunas as coluna (coluna.chave)}
                            {@const unidades = celula(linha.chave, coluna.chave)}
                            <td>
                                {#if unidades.length === 0}
                                    <span class="sys-muted">—</span>
                                {:else}
                                    <ul class="gs-matriz-unidades">
                                        {#each unidades as unidade (unidade.chave)}
                                            <li
                                                class="gs-matriz-unidade"
                                                class:gs-matriz-unidade-cor={unidade.moduloid !== ''}
                                                style={estiloModulo(unidade.moduloid)}
                                                title={nomeModulo(unidade.moduloid)}
                                            >
                                                <span class="gs-matriz-nome">{unidade.nome}</span>
                                                <span class="gs-oculto-leitor">{nomeModulo(unidade.moduloid)}</span>
                                                {#if unidade.carga}
                                                    <Selo tom="neutro" tamanho="sm" classe="gs-matriz-carga">
                                                        {unidade.carga} h
                                                    </Selo>
                                                {/if}
                                                {#if unidade.prerequisitos.length > 0}
                                                    <span class="gs-matriz-prerequisito">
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
                    {#each colunas as coluna (coluna.chave)}
                        <td>{formatarCarga(total(coluna.chave))} h</td>
                    {/each}
                </tr>
            </tfoot>
        </Table>
    </div>
{/if}

{#if !carregandoCursos && !erroCursos && cursoId > 0 && curriculoId > 0}
    <section class="gs-matriz-competencias" aria-labelledby="gs-matriz-competencias-titulo">
        <h4 id="gs-matriz-competencias-titulo" class="gs-matriz-competencias-titulo">
            Competências do perfil por competências
        </h4>
        {#if erroCompetencias}
            <p class="sys-vazio" role="alert">{erroCompetencias}</p>
        {:else if perfisDoCurso.length === 0}
            <p class="sys-vazio">O vínculo do curso não tem perfil por competências.</p>
        {:else}
            <p class="sys-muted gs-matriz-dica">
                {perfisDoCurso.map((perfil) => perfil.title || perfil.name).join(', ')} ·
                {conteudosDoCurriculo.length} conteúdo(s) curricular(es) no currículo {nomeCurriculo}; a
                porcentagem é sobre esse total.
            </p>
            {#if competenciasDoPerfil.length === 0}
                <p class="sys-vazio">O perfil por competências não tem competências.</p>
            {:else}
                <Table hoverable={true} striped={true} border={false} class="sys-tabela gs-matriz-competencias-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Competência</th>
                            <th scope="col" class="gs-matriz-numero">Conteúdos relacionados</th>
                            <th scope="col">% dos conteúdos do currículo</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each competenciasDoPerfil as competencia (competencia.id)}
                            <TableBodyRow>
                                <td>
                                    <span class="gs-matriz-nome">{competencia.nome}</span>
                                    {#if competencia.descricao}
                                        <span class="gs-matriz-prerequisito">{competencia.descricao}</span>
                                    {/if}
                                </td>
                                <td class="gs-matriz-numero">{competencia.quantidade}</td>
                                <td>
                                    <span class="gs-matriz-pct">
                                        <span class="gs-matriz-barra" role="img"
                                            aria-label={`${competencia.nome}: ${formatarPercentual(competencia.percentual)}`}>
                                            <span class="gs-matriz-barra-valor"
                                                style={`width: ${Math.min(100, competencia.percentual)}%`}></span>
                                        </span>
                                        {formatarPercentual(competencia.percentual)}
                                    </span>
                                </td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            {/if}
        {/if}
    </section>
{/if}

<style>
    .gs-matriz {
        min-width: 0;
        overflow: auto;
        padding: 0.25rem 0.25rem 0.75rem;
    }
    .gs-matriz-filtros-curso {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem 1rem;
        align-items: flex-start;
        margin: 0 0 0.75rem;
    }
    .gs-matriz-dica {
        margin: 0 0 0.5rem;
        font-size: 0.8rem;
    }
    :global(.gs-matriz-tabela) {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        min-width: 46rem;
    }
    .gs-matriz-legenda {
        caption-side: top;
        text-align: left;
        font-weight: 650;
        font-size: 0.85rem;
        padding-bottom: 0.35rem;
        color: var(--sys-texto);
    }
    :global(.gs-matriz-tabela) th,
    :global(.gs-matriz-tabela) td {
        vertical-align: top;
        text-align: left;
        padding: 0.5rem 0.55rem;
    }
    :global(.gs-matriz-tabela) thead th {
        font-size: 0.78rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 2px solid var(--color-base-300);
        white-space: nowrap;
    }
    /* Primeira coluna (Campo curricular) com a mesma largura fixa da matriz do
       Relatório de curso (8rem). Com `table-layout: fixed` a largura vem da
       primeira linha, então vale para o cabeçalho, o corpo e o rodapé; o nome
       longo quebra dentro da coluna (o cabeçalho tem `nowrap`). */
    :global(.gs-matriz-tabela) tr > :first-child {
        width: 8rem;
        min-width: 8rem;
        max-width: 8rem;
        white-space: normal;
        overflow-wrap: anywhere;
        hyphens: auto;
    }
    :global(.gs-matriz-tabela) tbody th {
        font-size: 0.78rem;
        border-right: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
    }
    :global(.gs-matriz-tabela) tbody td {
        border-top: 1px solid var(--color-base-300);
        border-right: 1px solid var(--color-base-300);
        font-size: 0.78rem;
    }
    :global(.gs-matriz-tabela) tfoot th,
    :global(.gs-matriz-tabela) tfoot td {
        border-top: 2px solid var(--color-base-300);
        font-size: 0.75rem;
        font-weight: 650;
        background: var(--sys-fundo-subtil);
    }
    .gs-matriz-unidades {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }
    .gs-matriz-unidade {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        padding-bottom: 0.3rem;
        border-bottom: 1px dashed var(--color-base-300);
    }
    .gs-matriz-unidade:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }
    /* Unidade colorida pelo módulo: a borda tracejada dá lugar a um cartão com a
       barra e o fundo claro da cor do módulo. */
    .gs-matriz-unidade-cor,
    .gs-matriz-unidade-cor:last-child {
        border-bottom: 0;
        border-left: 4px solid var(--gs-cor-modulo);
        background: var(--gs-fundo-modulo);
        padding: 0.3rem 0.4rem;
        border-radius: var(--sys-raio);
    }
    .gs-matriz-cor {
        display: inline-block;
        width: 0.75rem;
        height: 0.75rem;
        margin-right: 0.35rem;
        vertical-align: -0.1rem;
        border-radius: 2px;
        background: var(--gs-cor-modulo);
    }
    .gs-matriz-modulos {
        list-style: none;
        margin: 0 0 0.5rem;
        padding: 0;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.9rem;
        font-size: 0.75rem;
        color: var(--sys-texto);
    }
    .gs-matriz-cor-neutra {
        background: transparent;
        border: 1px solid var(--color-base-300);
    }
    /* Nome do módulo só para o leitor de tela: a cor não é o único sinal. */
    .gs-oculto-leitor {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }
    .gs-matriz-competencias {
        display: grid;
        gap: 0.4rem;
        margin-top: 1rem;
        min-width: 0;
        overflow-x: auto;
    }
    .gs-matriz-competencias-titulo {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-matriz-competencias td,
    .gs-matriz-competencias th {
        font-size: 0.8rem;
        vertical-align: top;
        padding: 0.45rem 0.55rem;
    }
    .gs-matriz-competencias .gs-matriz-nome,
    .gs-matriz-competencias .gs-matriz-prerequisito {
        display: block;
    }
    .gs-matriz-numero {
        text-align: right;
        white-space: nowrap;
    }
    .gs-matriz-pct {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        white-space: nowrap;
    }
    .gs-matriz-barra {
        display: inline-block;
        width: 8rem;
        height: 0.6rem;
        background: var(--sys-fundo-subtil);
        border: 1px solid var(--color-base-300);
    }
    .gs-matriz-barra-valor {
        display: block;
        height: 100%;
        background: var(--sys-brand);
    }
    .gs-matriz-nome {
        font-weight: 600;
        color: var(--sys-texto);
    }
    /* O selo é do componente `Selo`: a classe extra chega por prop e o seletor
       precisa ser global, senão a regra some do CSS compilado. */
    :global(.gs-matriz-carga) {
        /* Fonte do selo vem do tema (`.sys-etiqueta`): tamanho e família únicos. */
        align-self: flex-start;
    }
    .gs-matriz-prerequisito {
        font-size: 0.7rem;
        color: var(--sys-muted);
    }

    @media print {
        .gs-matriz {
            overflow: visible;
            padding: 0;
        }
        .gs-matriz-dica,
        .gs-matriz-filtros-curso {
            display: none;
        }
        :global(.gs-matriz-tabela) {
            min-width: 0;
            font-size: 8pt;
        }
        :global(.gs-matriz-tabela) tr {
            break-inside: avoid;
        }
        .gs-matriz-unidade-cor,
        .gs-matriz-barra-valor,
        .gs-matriz-cor {
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
    }
</style>
