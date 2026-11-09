<script lang="ts">
    // Modelo de design do currículo (`modeloDesignCurriculo.odt`).
    //
    // A vista é somente leitura: mostra a estrutura que o documento modelo pede
    // — a identificação do currículo (título, descrição e data de início), a
    // tabela de organização (período, campo curricular, unidade didática, carga
    // horária, módulo e avaliações) e, por unidade didática, as avaliações com as
    // ementas e, por ementa, os conteúdos curriculares com tipo, natureza e
    // competências. Editar continua no mapa (Design → Mapa); aqui nada é gravado.
    import { onMount } from 'svelte';
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../lib/api';
    import { dataCurta, SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        AvaliacaoCurriculo,
        CampoCurricular,
        Curriculo,
        Ementa,
        ElementoCurricular,
        TipoModuloCurriculo,
        TipoPeriodoCurriculo,
        UnidadeCurricular,
        VinculoCurriculo,
    } from './types';

    let { config }: { config: ConfigApp } = $props();

    /** Resposta de `curriculo_listar`. */
    interface DadosCurriculo {
        curriculos: Curriculo[];
        vinculos: VinculoCurriculo[];
        avaliacoes: AvaliacaoCurriculo[];
        modulos: TipoModuloCurriculo[];
        periodos: TipoPeriodoCurriculo[];
        campos: CampoCurricular[];
    }

    /** Resposta de `unidade_listar`. */
    interface DadosUnidades {
        unidades: UnidadeCurricular[];
        ementas: Ementa[];
        elementos: ElementoCurricular[];
    }

    let curriculos = $state<Curriculo[]>([]);
    let vinculos = $state<VinculoCurriculo[]>([]);
    let avaliacoes = $state<AvaliacaoCurriculo[]>([]);
    let unidades = $state<UnidadeCurricular[]>([]);
    let ementas = $state<Ementa[]>([]);
    let elementos = $state<ElementoCurricular[]>([]);
    let curriculoid = $state(0);
    let carregando = $state(true);
    let erro = $state('');

    onMount(async () => {
        const [lista, catalogo] = await Promise.all([
            operationApi<DadosCurriculo>(config.apiUrl, config.sesskey, 'curriculo_listar'),
            operationApi<DadosUnidades>(config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
            return;
        }
        if (!catalogo.ok) {
            erro = catalogo.error;
            return;
        }
        curriculos = lista.curriculos;
        vinculos = lista.vinculos;
        avaliacoes = lista.avaliacoes;
        unidades = catalogo.unidades;
        ementas = catalogo.ementas;
        elementos = catalogo.elementos;
        // O primeiro currículo já abre com a estrutura à vista: a tela não nasce vazia.
        curriculoid = curriculos[0]?.id ?? 0;
    });

    let selecionado = $derived(curriculos.find((curriculo) => curriculo.id === curriculoid) ?? null);

    /** Vínculos do currículo escolhido, na ordem período → módulo → unidade. */
    let vinculosDoCurriculo = $derived(vinculos
        .filter((vinculo) => vinculo.curriculoid === curriculoid)
        .sort((a, b) => (a.periodonome || '').localeCompare(b.periodonome || '', 'pt-BR')
            || (a.modulonome || '').localeCompare(b.modulonome || '', 'pt-BR')
            || (a.unidadecurricularnome || '').localeCompare(b.unidadecurricularnome || '', 'pt-BR')));

    /** Unidades didáticas do currículo, uma vez cada, na ordem dos vínculos. */
    let unidadesDoCurriculo = $derived.by(() => {
        const ids: number[] = [];
        for (const vinculo of vinculosDoCurriculo) {
            if (!ids.includes(vinculo.unidadecurricularid)) {
                ids.push(vinculo.unidadecurricularid);
            }
        }
        return ids
            .map((id) => unidades.find((unidade) => unidade.id === id))
            .filter((unidade): unidade is UnidadeCurricular => Boolean(unidade));
    });

    /** Carga horária total do currículo (soma dos vínculos). */
    let cargaTotal = $derived(vinculosDoCurriculo.reduce((total, vinculo) => total + (vinculo.cargahoraria || 0), 0));

    /** Avaliações da unidade no currículo: pelo vínculo e pela unidade didática. */
    function avaliacoesDaUnidade(vinculo: VinculoCurriculo): AvaliacaoCurriculo[] {
        return avaliacoes.filter((avaliacao) => avaliacao.vinculoid === vinculo.id
            || avaliacao.unidadecurricularids.includes(vinculo.unidadecurricularid));
    }

    /** Avaliações de todos os vínculos da unidade, sem repetir o id. */
    function avaliacoesDoVinculo(vinculo: VinculoCurriculo): AvaliacaoCurriculo[] {
        return avaliacoesDaUnidade(vinculo);
    }

    /** Texto das avaliações na tabela de organização. */
    function textoAvaliacoes(vinculo: VinculoCurriculo): string {
        const lista = avaliacoesDaUnidade(vinculo);
        if (lista.length > 0) {
            return lista.map((avaliacao) => avaliacao.sigla
                ? `${avaliacao.title} (${avaliacao.sigla})` : avaliacao.title).join(' · ');
        }
        return vinculo.avaliacoes.length > 0
            ? vinculo.avaliacoes.map((avaliacao) => avaliacao.title).join(' · ')
            : '';
    }

    /**
     * Ementas que o modelo mostra sob cada unidade didática.
     *
     * A cadeia do documento é avaliação → ementas vinculadas. Sem avaliação
     * cadastrada, valem as ementas que citam a própria unidade, para a unidade
     * não aparecer sem conteúdo.
     */
    function ementasDaUnidade(vinculo: VinculoCurriculo): Ementa[] {
        const ids: number[] = [];
        for (const avaliacao of avaliacoesDaUnidade(vinculo)) {
            for (const ementaid of avaliacao.ementaids) {
                if (!ids.includes(ementaid)) {
                    ids.push(ementaid);
                }
            }
        }
        if (ids.length === 0) {
            for (const ementa of ementas) {
                if (ementa.unidadecurricularids.includes(vinculo.unidadecurricularid)) {
                    ids.push(ementa.id);
                }
            }
        }
        return ids
            .map((id) => ementas.find((ementa) => ementa.id === id))
            .filter((ementa): ementa is Ementa => Boolean(ementa));
    }

    /** Conteúdos curriculares de uma ementa. */
    function conteudosDaEmenta(ementa: Ementa): ElementoCurricular[] {
        return elementos.filter((elemento) => elemento.ementaids.includes(ementa.id));
    }

    /** Natureza do conteúdo: Te, Pr, Te/Pr ou vazio. */
    function natureza(elemento: ElementoCurricular): string {
        if (elemento.teoria && elemento.pratica) {
            return 'Te/Pr';
        }
        if (elemento.teoria) {
            return 'Te';
        }
        return elemento.pratica ? 'Pr' : '';
    }

    /** O mesmo vínculo da unidade aparece uma vez por módulo/período. */
    function vinculoDaUnidade(unidadeid: number): VinculoCurriculo | null {
        return vinculosDoCurriculo.find((vinculo) => vinculo.unidadecurricularid === unidadeid) ?? null;
    }
</script>

<div class="gs-modelo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando o design do currículo…</p>
    {:else if curriculos.length === 0}
        <p class="sys-vazio">Nenhum currículo cadastrado.</p>
    {:else}
        <label class="sys-label" for="gs-modelo-curriculo">Currículo</label>
        <select id="gs-modelo-curriculo" class="sys-selecao" value={curriculoid}
            onchange={(evento) => (curriculoid = Number(evento.currentTarget.value))}>
            {#each curriculos as curriculo (curriculo.id)}
                <option value={curriculo.id}>{curriculo.title}</option>
            {/each}
        </select>

        {#if selecionado}
            <section class="sys-cartao gs-modelo-bloco" aria-labelledby="gs-modelo-identificacao">
                <div class="sys-cartao-corpo">
                    <h4 id="gs-modelo-identificacao" class="gs-modelo-titulo">{selecionado.title}</h4>
                    <dl class="gs-modelo-dados">
                        <dt>Descrição (currículo)</dt>
                        <dd>{selecionado.description || SEM_DATA}</dd>
                        <dt>Data de início</dt>
                        <dd>{selecionado.datainicio ? dataCurta(selecionado.datainicio) : SEM_DATA}</dd>
                        <dt>Unidades didáticas</dt>
                        <dd>{unidadesDoCurriculo.length}</dd>
                        <dt>Carga horária total</dt>
                        <dd>{cargaTotal} h</dd>
                    </dl>
                </div>
            </section>

            <section class="sys-cartao gs-modelo-bloco" aria-labelledby="gs-modelo-organizacao">
                <div class="sys-cartao-corpo">
                    <h4 id="gs-modelo-organizacao" class="gs-modelo-titulo">Organização do currículo</h4>
                    <p class="sys-muted">
                        A estrutura é organizada por período e por campo curricular, com a unidade didática,
                        a carga horária, o módulo e as avaliações de cada unidade.
                    </p>
                    {#if vinculosDoCurriculo.length === 0}
                        <p class="sys-vazio">Nenhuma unidade didática vinculada a este currículo.</p>
                    {:else}
                        <div class="gs-modelo-tabela">
                            <Table hoverable={true} striped={true} border={false}
                                class="sys-tabela" aria-label="Organização do currículo">
                                <thead>
                                    <tr>
                                        <th scope="col">Período</th>
                                        <th scope="col">Campo curricular</th>
                                        <th scope="col">Unidade didática</th>
                                        <th scope="col">Carga horária</th>
                                        <th scope="col">Módulo</th>
                                        <th scope="col">Avaliações da unidade didática</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each vinculosDoCurriculo as vinculo (vinculo.id)}
                                        <TableBodyRow>
                                            <td>{vinculo.periodonome || SEM_DATA}</td>
                                            <td>{vinculo.camponome || SEM_DATA}</td>
                                            <td>
                                                {vinculo.unidadecurricularnome}
                                                {#if vinculo.prerequisitos.length > 0}
                                                    <span class="gs-modelo-nota">
                                                        Pré-requisitos: {vinculo.prerequisitos.join(', ')}
                                                    </span>
                                                {/if}
                                            </td>
                                            <td>{vinculo.cargahoraria ? `${vinculo.cargahoraria} h` : SEM_DATA}</td>
                                            <td>{vinculo.modulonome || SEM_DATA}</td>
                                            <td>{textoAvaliacoes(vinculo) || SEM_DATA}</td>
                                        </TableBodyRow>
                                    {/each}
                                </tbody>
                            </Table>
                        </div>
                    {/if}
                </div>
            </section>

            {#each unidadesDoCurriculo as unidade (unidade.id)}
                {@const vinculo = vinculoDaUnidade(unidade.id)}
                <section class="sys-cartao gs-modelo-bloco" aria-labelledby={`gs-modelo-unidade-${unidade.id}`}>
                    <div class="sys-cartao-corpo">
                        <h4 id={`gs-modelo-unidade-${unidade.id}`} class="gs-modelo-titulo">
                            {unidade.title}
                        </h4>
                        <dl class="gs-modelo-dados">
                            <dt>Sigla</dt>
                            <dd>{unidade.sigla || SEM_DATA}</dd>
                            <dt>Tipo de unidade didática</dt>
                            <dd>{unidade.tiponome || SEM_DATA}</dd>
                            <dt>Descrição (unidade didática)</dt>
                            <dd>{unidade.description || SEM_DATA}</dd>
                        </dl>

                        {#if vinculo}
                            {@const listaAvaliacoes = avaliacoesDoVinculo(vinculo)}
                            <h5 class="gs-modelo-subtitulo">Avaliações da unidade didática</h5>
                            {#if listaAvaliacoes.length === 0}
                                <p class="sys-vazio">Nenhuma avaliação cadastrada para esta unidade didática.</p>
                            {:else}
                                <div class="gs-modelo-tabela">
                                    <Table hoverable={true} striped={true} border={false}
                                        class="sys-tabela" aria-label={`Avaliações de ${unidade.title}`}>
                                        <thead>
                                            <tr>
                                                <th scope="col">Avaliação</th>
                                                <th scope="col">Ementas vinculadas</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {#each listaAvaliacoes as avaliacao (avaliacao.id)}
                                                <TableBodyRow>
                                                    <td>
                                                        {avaliacao.title}{avaliacao.sigla ? ` (${avaliacao.sigla})` : ''}
                                                        {#if avaliacao.tipos.length > 0}
                                                            <span class="gs-modelo-nota">
                                                                Modalidades: {avaliacao.tipos.join(', ')}
                                                            </span>
                                                        {/if}
                                                    </td>
                                                    <td>{avaliacao.ementas.length > 0
                                                        ? avaliacao.ementas.join(', ') : SEM_DATA}</td>
                                                </TableBodyRow>
                                            {/each}
                                        </tbody>
                                    </Table>
                                </div>
                            {/if}

                            {@const listaEmentas = ementasDaUnidade(vinculo)}
                            {#each listaEmentas as ementa (ementa.id)}
                                <div class="gs-modelo-ementa">
                                    <h5 class="gs-modelo-subtitulo">Ementa: {ementa.title}</h5>
                                    <dl class="gs-modelo-dados">
                                        <dt>Descrição (ementa)</dt>
                                        <dd>{ementa.description || SEM_DATA}</dd>
                                    </dl>
                                    <h6 class="gs-modelo-subtitulo">Conteúdos curriculares</h6>
                                    {#if conteudosDaEmenta(ementa).length === 0}
                                        <p class="sys-vazio">Nenhum conteúdo curricular nesta ementa.</p>
                                    {:else}
                                        <div class="gs-modelo-tabela">
                                            <Table hoverable={true} striped={true} border={false}
                                                class="sys-tabela" aria-label={`Conteúdos de ${ementa.title}`}>
                                                <thead>
                                                    <tr>
                                                        <th scope="col">Conteúdo curricular</th>
                                                        <th scope="col">Descrição (conteúdo curricular)</th>
                                                        <th scope="col">Tipo de conteúdo</th>
                                                        <th scope="col">Natureza do conteúdo</th>
                                                        <th scope="col">Competências relacionadas</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {#each conteudosDaEmenta(ementa) as conteudo (conteudo.id)}
                                                        <TableBodyRow>
                                                            <td>{conteudo.title}</td>
                                                            <td>{conteudo.description || SEM_DATA}</td>
                                                            <td>{conteudo.tiposconteudo.length > 0
                                                                ? conteudo.tiposconteudo.join(', ') : SEM_DATA}</td>
                                                            <td>{natureza(conteudo) || SEM_DATA}</td>
                                                            <td>{conteudo.competencias.length > 0
                                                                ? conteudo.competencias.join(', ') : SEM_DATA}</td>
                                                        </TableBodyRow>
                                                    {/each}
                                                </tbody>
                                            </Table>
                                        </div>
                                    {/if}
                                </div>
                            {/each}
                        {/if}
                    </div>
                </section>
            {/each}
        {/if}
    {/if}
</div>

<style>
    .gs-modelo {
        display: grid;
        gap: 0.9rem;
    }
    .gs-modelo-bloco {
        margin: 0;
    }
    .gs-modelo-titulo {
        margin: 0 0 0.35rem;
        font-size: 1.05rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-modelo-subtitulo {
        margin: 0.9rem 0 0.35rem;
        font-size: 0.95rem;
        font-weight: 650;
        color: var(--sys-texto);
    }
    .gs-modelo-dados {
        display: grid;
        grid-template-columns: minmax(9rem, 14rem) minmax(0, 1fr);
        gap: 0.25rem 0.75rem;
        margin: 0;
    }
    .gs-modelo-dados dt {
        font-weight: 600;
        color: var(--sys-muted);
    }
    .gs-modelo-dados dd {
        margin: 0;
        overflow-wrap: anywhere;
    }
    .gs-modelo-tabela {
        overflow-x: auto;
        margin-top: 0.4rem;
    }
    .gs-modelo-nota {
        display: block;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }
    .gs-modelo-ementa {
        margin-top: 0.75rem;
        padding-top: 0.6rem;
        border-top: 1px solid var(--color-base-300);
    }
    @media (max-width: 700px) {
        .gs-modelo-dados {
            grid-template-columns: 1fr;
        }
    }
</style>
